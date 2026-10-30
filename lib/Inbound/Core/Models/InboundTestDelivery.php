<?php

namespace Siren\Inbound\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One delivery received on a test-mode inbound connection.
 *
 * This is the whole footprint of a test event. It is not a transaction, a
 * conversion, or an obligation, and nothing reads it to pay, report, or bill.
 * It records what the delivery would have done on a live connection, and
 * who the tracking id would have credited, so a merchant can check their
 * setup before going live.
 *
 * A delivery refused for arriving in the wrong mode is kept here too, with
 * the {@see self::OUTCOME_REFUSED} outcome, so the merchant can see it.
 *
 * @see \Siren\Inbound\Service\Services\InboundTestModeService
 */
final class InboundTestDelivery implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    public const OUTCOME_SALE = InboundTestPreview::OUTCOME_SALE;
    public const OUTCOME_RENEWAL = InboundTestPreview::OUTCOME_RENEWAL;
    public const OUTCOME_REFUND = InboundTestPreview::OUTCOME_REFUND;
    public const OUTCOME_PRODUCT = InboundTestPreview::OUTCOME_PRODUCT;
    public const OUTCOME_COUPON = InboundTestPreview::OUTCOME_COUPON;
    public const OUTCOME_IGNORED = InboundTestPreview::OUTCOME_IGNORED;
    public const OUTCOME_REFUSED = 'refused';

    protected string $sourceSlug;
    protected string $outcome;
    protected ?string $eventId;
    protected ?string $eventType;
    protected ?string $note;
    protected ?int $amount;
    protected ?string $currency;
    protected ?string $externalId;
    protected ?string $customerId;
    protected ?int $opportunityId;
    protected ?int $transactionId;

    /** @var list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}> */
    protected array $credits;

    /**
     * @param list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}> $credits
     * @param int|null $transactionId The test transaction the delivery recorded or refunded, 0 once it is deleted, or null when it recorded none.
     */
    public function __construct(
        int       $id,
        string    $sourceSlug,
        string    $outcome,
        ?string   $eventId = null,
        ?string   $eventType = null,
        ?string   $note = null,
        ?int      $amount = null,
        ?string   $currency = null,
        ?string   $externalId = null,
        ?string   $customerId = null,
        ?int      $opportunityId = null,
        array     $credits = [],
        ?DateTime $createdDate = null,
        ?int      $transactionId = null
    ) {
        $this->transactionId = $transactionId;
        $this->id = $id;
        $this->sourceSlug = $sourceSlug;
        $this->outcome = $outcome;
        $this->eventId = $eventId;
        $this->eventType = $eventType;
        $this->note = $note;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->externalId = $externalId;
        $this->customerId = $customerId;
        $this->opportunityId = $opportunityId;
        $this->credits = $credits;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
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
     * The test transaction the delivery recorded, renewed or refunded, or
     * null when it recorded none. Zero when it recorded one that was deleted
     * since, so the log can still say it was recorded.
     */
    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    /**
     * Whether the delivery recorded a test transaction, kept or deleted since.
     * Rows logged before test-mode deliveries were recorded never did.
     */
    public function recordedTransaction(): bool
    {
        return $this->transactionId !== null;
    }

    /**
     * Who a live sale would have credited, from the tracking id's referrals.
     *
     * @return list<array{collaboratorId: int, collaboratorName: string, programId: int, programName: string}>
     */
    public function getCredits(): array
    {
        return $this->credits;
    }
}
