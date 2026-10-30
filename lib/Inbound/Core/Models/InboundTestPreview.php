<?php

namespace Siren\Inbound\Core\Models;

/**
 * What a test-mode delivery does, read from the payload alone.
 *
 * Built by a source's preview ({@see \Siren\Inbound\Core\Interfaces\SupportsTestMode::previewTestEvent()})
 * before the delivery is recorded. It carries no Siren records, only the
 * values the live path reads: the outcome, the amount, the order and
 * customer ids, and the tracking id used for attribution.
 */
final class InboundTestPreview
{
    public const OUTCOME_SALE = 'sale';
    public const OUTCOME_RENEWAL = 'renewal';
    public const OUTCOME_REFUND = 'refund';
    /** A store product made, changed or deleted. */
    public const OUTCOME_PRODUCT = 'product';
    /** A store coupon or promotion code made or changed. */
    public const OUTCOME_COUPON = 'coupon';
    public const OUTCOME_IGNORED = 'ignored';

    protected string $outcome;
    protected ?string $eventId;
    protected ?string $eventType;
    protected ?string $note;
    protected ?int $amount;
    protected ?string $currency;
    protected ?string $externalId;
    protected ?string $customerId;
    protected ?int $opportunityId;

    /** @var list<string> */
    protected array $refundCandidates;

    /**
     * @param string $outcome One of the OUTCOME_* constants.
     * @param string|null $eventId The platform's event id.
     * @param string|null $eventType The platform's event type.
     * @param string|null $note Why the delivery was ignored, or other context.
     * @param int|null $amount The order amount in minor units.
     * @param string|null $currency The lowercase currency code.
     * @param string|null $externalId The order id the live path would record.
     * @param string|null $customerId The platform's customer id.
     * @param int|null $opportunityId The Siren tracking id on the payload.
     * @param list<string> $refundCandidates Order ids a refund would look for.
     */
    public function __construct(
        string  $outcome,
        ?string $eventId = null,
        ?string $eventType = null,
        ?string $note = null,
        ?int    $amount = null,
        ?string $currency = null,
        ?string $externalId = null,
        ?string $customerId = null,
        ?int    $opportunityId = null,
        array   $refundCandidates = []
    ) {
        $this->outcome = $outcome;
        $this->eventId = $eventId;
        $this->eventType = $eventType;
        $this->note = $note;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->externalId = $externalId;
        $this->customerId = $customerId;
        $this->opportunityId = $opportunityId;
        $this->refundCandidates = $refundCandidates;
    }

    /**
     * Builds a preview for a delivery the live path would ignore.
     *
     * @param string $note Why it would be ignored.
     * @param string|null $eventId The platform's event id.
     * @param string|null $eventType The platform's event type.
     * @return self
     */
    public static function ignored(string $note, ?string $eventId = null, ?string $eventType = null): self
    {
        return new self(self::OUTCOME_IGNORED, $eventId, $eventType, $note);
    }

    public function getOutcome(): string
    {
        return $this->outcome;
    }

    public function getEventId(): ?string
    {
        return $this->eventId;
    }

    public function getEventType(): ?string
    {
        return $this->eventType;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getCustomerId(): ?string
    {
        return $this->customerId;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    /**
     * @return list<string>
     */
    public function getRefundCandidates(): array
    {
        return $this->refundCandidates;
    }
}
