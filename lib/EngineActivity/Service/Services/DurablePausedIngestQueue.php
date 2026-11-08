<?php

namespace Siren\EngineActivity\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EngineActivity\Core\Support\PausedRequestMinimizer;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Queues\Core\Exceptions\QueueWriteFailedException;
use Siren\Queues\Core\Interfaces\DurableQueue;
use Siren\Queues\Core\Interfaces\QueueClock;

/**
 * Keeps a paused org's inbound events in its durable queue until the engine resumes.
 *
 * The queue is capped per org so a paused org cannot grow storage without
 * limit. Past a cap the event is not stored, and a paused org gets the 429
 * it always got:
 *
 * - {@see MAX_WAITING} events waiting at once.
 * - {@see MAX_REQUEST_BYTES} per stored request. An ordinary visit is a few
 *   hundred bytes and a Stripe or Shopify delivery a few kilobytes.
 * - {@see MAX_WAIT_DAYS} for the oldest waiting event. A usage pause ends at
 *   the monthly reset at the latest, so there a queue older than that means
 *   replay has stopped working, and taking more events would only hide it. An
 *   org whose plan ended stays paused until it chooses one, so its queue can
 *   reach this cap too. What is already stored stays.
 *
 * A capped event is refused, never dropped after it was accepted. Every
 * event the queue answered for is replayed.
 *
 * @see PausedIngestConsumer Where the events are replayed.
 */
class DurablePausedIngestQueue implements PausedIngestQueue
{
    public const MAX_WAITING = 10000;

    public const MAX_REQUEST_BYTES = 65536;

    public const MAX_WAIT_DAYS = 35;

    /** Headers that carry a credential. The replay never needs one, so they are not stored. */
    protected const UNSTORED_HEADERS = ['authorization', 'proxy-authorization', 'cookie', 'x-api-key', 'x-siren-api-key'];

    public function __construct(
        protected DurableQueue $queue,
        protected EngineGate $gate,
        protected PropertyContextProvider $properties,
        protected QueueClock $clock,
        protected LoggerStrategy $logger
    ) {
    }

    /** @inheritDoc */
    public function mustQueue(): bool
    {
        if (!$this->gate->isOpen()) {
            return true;
        }

        // The engine is running. Events that arrived while it was paused are
        // still replayed first, so a new one waits behind them.
        try {
            return $this->queue->hasWaiting(PausedIngest::QUEUE);
        } catch (QueueWriteFailedException $e) {
            $this->logger->logException($e);

            return false;
        }
    }

    /** @inheritDoc */
    public function hasWaiting(): bool
    {
        try {
            return $this->queue->hasWaiting(PausedIngest::QUEUE);
        } catch (QueueWriteFailedException $e) {
            throw new DatastoreErrorException(\esc_html($e->getMessage()), 0, $e);
        }
    }

    /** @inheritDoc */
    public function hasRoom(): bool
    {
        return !$this->isFull();
    }

    /** @inheritDoc */
    public function queue(string $kind, Request $request, ?int $opportunityId = null): ?PausedIngest
    {
        $stored = PausedRequestMinimizer::minimize($kind, $this->storedRequest($request));
        $json = json_encode($stored);

        if ($json === false || strlen($json) > static::MAX_REQUEST_BYTES) {
            $this->logger->warning('A paused event was too large to queue, so it was refused.', [
                'kind' => $kind,
                'bytes' => $json === false ? null : strlen($json),
            ]);

            return null;
        }

        if ($this->isFull()) {
            return null;
        }

        try {
            $item = $this->queue->push(
                PausedIngest::QUEUE,
                $kind,
                PausedIngest::queuedPayload($stored, $opportunityId, $this->properties->getWritePropertyId()),
                PausedIngest::ORDER_KEY
            );
        } catch (QueueWriteFailedException $e) {
            $this->logger->logException($e);

            return null;
        }

        return PausedIngest::fromQueuedItem($item);
    }

    /** @inheritDoc */
    public function summary(): array
    {
        $summary = $this->queue->summary(PausedIngest::QUEUE);

        return [
            'waiting' => $summary->waiting,
            'failed' => $summary->failed,
            'oldestWaiting' => $summary->oldestWaiting?->format('Y-m-d H:i:s'),
        ];
    }

    /** @inheritDoc */
    public function requestReplay(): void
    {
        // Asking never fails the billing change that asked. The sweep asks
        // again within minutes.
        $this->queue->requestDrain(PausedIngest::QUEUE);
    }

    /**
     * Whether a cap stops another event from being stored. A queue that
     * cannot be read counts as full.
     */
    protected function isFull(): bool
    {
        $summary = $this->queue->summary(PausedIngest::QUEUE);

        if ($summary->waiting >= static::MAX_WAITING) {
            $this->logger->warning('The paused event queue is full, so a new event was refused.', [
                'waiting' => $summary->waiting,
            ]);

            return true;
        }

        $oldest = $summary->oldestWaiting;

        if ($oldest !== null && $oldest < $this->clock->now()->sub(new \DateInterval('P' . static::MAX_WAIT_DAYS . 'D'))) {
            $this->logger->warning('Paused events have waited longer than any pause should last, so a new event was refused.');

            return true;
        }

        return false;
    }

    /**
     * The request without credentials. {@see PausedRequestMinimizer} then
     * takes out the raw body and the shopper's details.
     *
     * @return array{params: array<string, mixed>, headers: array<string, mixed>, body: string}
     */
    protected function storedRequest(Request $request): array
    {
        $headers = [];

        foreach ($request->getHeaders() as $name => $value) {
            $name = strtolower((string) $name);

            if (!in_array($name, self::UNSTORED_HEADERS, true)) {
                $headers[$name] = $value;
            }
        }

        return [
            'params' => $request->getParams(),
            'headers' => $headers,
            'body' => (string) $request->getBody(),
        ];
    }
}
