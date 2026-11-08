<?php

namespace Siren\EngineActivity\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Core\Exceptions\WaitingForRecordException;
use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Models\PausedIngest;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Exceptions\EventReferenceNotFoundException;
use Siren\Queues\Core\Datastores\QueuedItem\Interfaces\QueuedItemDatastore;
use Siren\Queues\Core\Interfaces\QueueConsumer;
use Siren\Queues\Core\Models\QueuedItem;
use Siren\Queues\Core\Models\QueueOutcome;
use Siren\Queues\Core\Models\QueuePolicy;

/**
 * Replays the current org's paused events, oldest first, while the engine is open.
 *
 * The events wait in the org's durable queue ({@see PausedIngest::QUEUE}),
 * and the queue's drainer hands them here one at a time. They all share one
 * order key, so they replay in the order they arrived.
 *
 * The gate is asked again before every event. Replaying does engine work,
 * and that work is metered as it happens, as live work is, toward the month
 * the event arrived in ({@see PausedIngestReplayScope}). So a replay of this
 * month's events can run out of allowance, and then the org pauses again and
 * the rest waits, the same as live traffic would. Nothing is counted toward
 * usage until it is replayed.
 *
 * Each replay and the removal of its event run as one unit of work, so an
 * event is either processed and gone, or untouched and still waiting.
 *
 * A replay that fails for no known reason may be a passing fault, so it holds
 * back the events after it and is tried again on the next drain, ahead of them.
 * It holds them back for that one drain, because every event in an org's queue
 * shares one order key, and one event that always fails must not stop the org.
 * If it fails again it is set aside as below, and the rest replay.
 *
 * An event set aside holds nothing back and is tried again no sooner than
 * {@see WAITING_RETRY_SECONDS} later, however many drains run meanwhile, so
 * its {@see MAX_ATTEMPTS} tries span about 20 minutes. After the last one it
 * is marked failed, with the reason, and logged as an error. These are set
 * aside from their first failure, because a later try is the only thing that
 * can help them:
 *
 * - An event that waits for a record that does not exist yet
 *   ({@see WaitingForRecordException}), such as store credit spent by a
 *   shopper not linked to a collaborator.
 * - An event that names a record Cloud does not have, unless it is the case
 *   below.
 *
 * An event that names the transaction of an order Cloud holds no transaction
 * for, with no sale for that order left ahead of it in the queue, is dropped.
 * The sale replayed and recorded nothing, as most orders from a connected store
 * with no affiliate do. Live, that answer stops the store sending the order's
 * completion or refund ({@see \Siren\Connect\Service\Services\ForwardedEventSender}),
 * but during a pause the store heard only 202, so it sent them. Dropping one
 * leaves Cloud as it would be live. While the order's sale is still ahead,
 * because it failed, the event is set aside and can follow it.
 *
 * An event refused on replay would have been a 4xx live, which its sender does
 * not retry. One the endpoint gave up on itself
 * ({@see PausedIngestRefusedException}) is dropped and logged. Any other is
 * marked failed at once and kept, because the store heard 202 and has no way
 * to know.
 */
class PausedIngestConsumer implements QueueConsumer
{
    public const MAX_ATTEMPTS = 5;

    /** The least time between two tries of an event that was set aside. */
    public const WAITING_RETRY_SECONDS = 300;

    /** Fields that name a transaction, by the order behind it. */
    protected const TRANSACTION_FIELDS = ['transaction', 'originalTransaction'];

    /** Events that write the transaction an order's later events name. */
    protected const ORDER_RECORDING_SLUGS = [ForwardedEventSlug::SALE_TRIGGERED, ForwardedEventSlug::RENEWAL_TRIGGERED];

    /** 4xx answers that say to try again, not that the event was refused. */
    protected const RETRYABLE_CLIENT_ERRORS = [408, 425, 429];

    public const BATCH = 500;

    public const TIME_BUDGET_SECONDS = 240;

    /** Longer than the time budget plus one slow replay, so the lock outlives the drain. */
    public const LOCK_SECONDS = 900;

    public function __construct(
        protected EngineGate $gate,
        protected PausedIngestReplayers $replayers,
        protected PausedIngestReplayScope $scope,
        protected LoggerStrategy $logger,
        protected QueuedItemDatastore $items
    ) {
    }

    public static function getQueueName(): string
    {
        return PausedIngest::QUEUE;
    }

    public function getPolicy(): QueuePolicy
    {
        return new QueuePolicy(
            baseDelaySeconds: self::WAITING_RETRY_SECONDS,
            maxDelaySeconds: self::WAITING_RETRY_SECONDS,
            batch: self::BATCH,
            timeBudgetSeconds: self::TIME_BUDGET_SECONDS,
            lockSeconds: self::LOCK_SECONDS,
            maxAttempts: self::MAX_ATTEMPTS,
        );
    }

    public function canDrain(): bool
    {
        return $this->gate->isOpen();
    }

    public function consume(QueuedItem $item): QueueOutcome
    {
        $event = PausedIngest::fromQueuedItem($item);
        $replayer = $this->replayers->forKind($event->getKind());

        if ($replayer === null) {
            return QueueOutcome::failed('Nothing replays events of kind "' . $event->getKind() . '".');
        }

        $this->scope->run($event, fn() => $replayer->replayPausedIngest($event));

        return QueueOutcome::done();
    }

    public function outcomeOfFailure(QueuedItem $item, \Throwable $failure): QueueOutcome
    {
        if ($failure instanceof PausedIngestRefusedException) {
            $this->logger->warning('A paused event was refused on replay and dropped: ' . $failure->getMessage(), $this->context($item));

            return QueueOutcome::discarded($failure->getMessage());
        }

        if ($this->namesNoRecord($failure) && $this->namesAnOrderWithNoSaleLeft($item, $failure)) {
            $this->logger->notice('A paused event was dropped because Cloud holds no transaction for its order, and no sale for it is left to replay. Live, the store would not have sent it: ' . $failure->getMessage(), $this->context($item));

            return QueueOutcome::discarded($failure->getMessage());
        }

        if ($this->wasRefused($failure)) {
            return QueueOutcome::failed($failure->getMessage());
        }

        $this->logger->warning('A paused event failed to replay and will be tried again: ' . $failure->getMessage(), $this->context($item) + [
            'attempts' => $item->getAttempts() + 1,
        ]);

        // The first unexplained failure may be a passing one, so nothing
        // overtakes it until the next drain has tried it again.
        if ($item->getAttempts() === 0 && !WaitingForRecordException::isIn($failure) && !$this->namesNoRecord($failure)) {
            return QueueOutcome::retry($failure->getMessage(), self::MAX_ATTEMPTS, holdsBack: true, delaySeconds: 0);
        }

        return QueueOutcome::retry($failure->getMessage(), self::MAX_ATTEMPTS, holdsBack: false, delaySeconds: self::WAITING_RETRY_SECONDS);
    }

    public function failed(QueuedItem $item, string $reason): void
    {
        $this->logger->error('A paused event could not be replayed and was set aside: ' . $reason, $this->context($item));
    }

    /**
     * Whether the endpoint answered that the event names a record it does not have.
     */
    protected function namesNoRecord(\Throwable $failure): bool
    {
        return $failure instanceof RestException
            && ($failure->getContext()['reason'] ?? null) === EventReferenceNotFoundException::REASON;
    }

    /**
     * Whether the endpoint refused the event outright, as it would have live.
     */
    protected function wasRefused(\Throwable $failure): bool
    {
        return $failure instanceof RestException
            && $failure->getCode() >= 400
            && $failure->getCode() < 500
            && !in_array($failure->getCode(), self::RETRYABLE_CLIENT_ERRORS, true)
            && !$this->namesNoRecord($failure);
    }

    /**
     * Whether a missing record is a transaction, and no sale ahead of this
     * event in the queue can still write it. A store sends the events about
     * one order in order, so its sale cannot be behind this event. A queue that
     * cannot be read leaves the answer as no, since the event can wait.
     */
    protected function namesAnOrderWithNoSaleLeft(QueuedItem $item, \Throwable $failure): bool
    {
        $field = $failure instanceof RestException ? ($failure->getContext()['field'] ?? null) : null;
        $name = is_string($field) && str_starts_with($field, 'data.') ? explode('.', $field)[1] : null;

        if (!in_array($name, self::TRANSACTION_FIELDS, true)) {
            return false;
        }

        $event = PausedIngest::fromQueuedItem($item);
        $reference = $event->getRequest()['params']['data'][$name] ?? null;

        if (!is_array($reference)) {
            return false;
        }

        try {
            $ahead = $this->items->andWhere([
                ['column' => 'queue', 'operator' => '=', 'value' => PausedIngest::QUEUE],
                ['column' => 'id', 'operator' => '<', 'value' => $item->getId()],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }

        foreach ($ahead as $row) {
            if ($row instanceof QueuedItem && $this->recordsOrder($row, $reference)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a queued event is the sale or renewal of the order a reference names.
     *
     * @param array<mixed> $reference
     */
    protected function recordsOrder(QueuedItem $row, array $reference): bool
    {
        $params = PausedIngest::fromQueuedItem($row)->getRequest()['params'];
        $data = $params['data'] ?? null;

        return in_array($params['eventSlug'] ?? null, self::ORDER_RECORDING_SLUGS, true)
            && is_array($data)
            && ($reference['bindingId'] ?? null) !== null
            && (string) ($data['bindingId'] ?? '') === (string) $reference['bindingId']
            && ($data['bindingType'] ?? null) === ($reference['bindingType'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    protected function context(QueuedItem $item): array
    {
        return [
            'pausedEventId' => $item->getId(),
            'kind' => $item->getKind(),
        ];
    }
}
