<?php

namespace Siren\EngineActivity\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Queues\Core\Models\QueuedItem;

/**
 * An inbound event that arrived while the org's engine was paused.
 *
 * A paused org gets no engine work, but a shopper's visit cannot be sent
 * again and Stripe and Shopify stop retrying after a while. So the event is
 * kept here, exactly as it was accepted, and replayed in arrival order once
 * the org can pay for the work again. Usage is counted by the replay, the way
 * it is for any event, so nothing is billed while the event waits.
 *
 * The request is stored after the receiving endpoint authenticated it and,
 * for a webhook, verified its signature. The replay trusts that check and
 * does not repeat it, because a signature with a timestamp would no longer
 * pass.
 *
 * The event waits in the org's durable queue named {@see QUEUE}, as a
 * {@see QueuedItem} whose payload holds the request and the context below.
 *
 * @see \Siren\EngineActivity\Core\Interfaces\PausedIngestQueue
 * @see \Siren\EngineActivity\Service\Services\PausedIngestConsumer
 */
final class PausedIngest implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /** The durable queue a paused org's events wait in. */
    public const QUEUE = 'paused_ingest';

    /**
     * The order key every paused event shares, so they replay in the order
     * they arrived and a failed one holds back the rest.
     */
    public const ORDER_KEY = 'arrival';

    /** A `POST /event/{slug}` ingest, such as `site-visited` or `sale`. */
    public const KIND_EVENT = 'event';

    /** A signed webhook delivery from an inbound source, such as Stripe or Shopify. */
    public const KIND_WEBHOOK = 'webhook';

    /** A referral visit from a hosted storefront's theme script. */
    public const KIND_STOREFRONT_VISIT = 'storefront_visit';

    /** An order claim from a hosted storefront's checkout pixel. */
    public const KIND_STOREFRONT_CLAIM = 'storefront_claim';

    /** Waiting for the engine to resume. */
    public const STATUS_WAITING = QueuedItem::STATUS_WAITING;

    /** Replayed and failed too many times. Kept so the merchant can see it. */
    public const STATUS_FAILED = QueuedItem::STATUS_FAILED;

    /**
     * @param int $id
     * @param string $kind One of the KIND_* values.
     * @param string $payload The stored request, as JSON. See {@see getRequest()}.
     * @param int|null $opportunityId The opportunity the event belongs to, when the receiving endpoint already knew it or reserved it.
     * @param int|null $writePropertyId The property the event was received for, restored before the replay.
     * @param string $status One of the STATUS_* values.
     * @param int $attempts How many replays have failed.
     * @param string|null $lastError Why the last replay failed.
     * @param DateTime|null $createdDate When the event arrived.
     */
    public function __construct(
        int       $id,
        private string $kind,
        private string $payload,
        private ?int $opportunityId,
        private ?int $writePropertyId,
        private string $status,
        private int $attempts,
        private ?string $lastError,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    /**
     * The paused event a queued item holds.
     */
    public static function fromQueuedItem(QueuedItem $item): self
    {
        $data = $item->getData();
        $request = $data['request'] ?? null;

        return new self(
            $item->getId(),
            $item->getKind(),
            is_array($request) ? (string) json_encode($request) : '{}',
            self::intOrNull($data['opportunityId'] ?? null),
            self::intOrNull($data['writePropertyId'] ?? null),
            $item->getStatus(),
            $item->getAttempts(),
            $item->getLastError(),
            $item->getCreatedDate()
        );
    }

    /**
     * What the durable queue stores for an accepted request.
     *
     * @param array{params: array<string, mixed>, headers: array<string, mixed>, body: string} $request
     * @return array<string, mixed>
     */
    public static function queuedPayload(array $request, ?int $opportunityId, ?int $writePropertyId): array
    {
        return [
            'request' => $request,
            'opportunityId' => $opportunityId,
            'writePropertyId' => $writePropertyId,
        ];
    }

    protected static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    /**
     * The raw stored JSON.
     */
    public function getPayload(): string
    {
        return $this->payload;
    }

    /**
     * The stored request: route and body params, headers, and the raw body.
     *
     * @return array{params: array<string, mixed>, headers: array<string, string>, body: string}
     */
    public function getRequest(): array
    {
        $decoded = json_decode($this->payload, true);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'params' => is_array($decoded['params'] ?? null) ? $decoded['params'] : [],
            'headers' => is_array($decoded['headers'] ?? null) ? $decoded['headers'] : [],
            'body' => is_string($decoded['body'] ?? null) ? $decoded['body'] : '',
        ];
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getWritePropertyId(): ?int
    {
        return $this->writePropertyId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }
}
