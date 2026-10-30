<?php

namespace Siren\Fulfillments\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Commerce\Models\Amount;

final class Payout implements DataModel, HasSingleIntIdentity, \Siren\Core\Interfaces\OwnedByCollaborator
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;
    protected int $value;
    protected string $currency;
    protected int $fulfillmentId;
    protected ?DateTime $datePaid;
    // Both default to null in the declaration, not only in the constructor.
    // Payouts are cached as serialized objects, and one cached before these
    // properties existed is restored without them. A typed property with no
    // default is then uninitialized, and reading it is a fatal.
    protected ?string $failureReason = null;
    protected ?DateTime $dateFailed = null;
    protected ?string $waitingReason = null;
    protected ?DateTime $dateWaiting = null;

    public function __construct(
        int       $id,
        int       $value,
        string    $currency,
        string    $status,
        int       $collaboratorId,
        int       $fulfillmentId,
        ?DateTime $datePaid = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        ?string   $failureReason = null,
        ?DateTime $dateFailed = null,
        ?string   $waitingReason = null,
        ?DateTime $dateWaiting = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->value = $value;
        $this->status = $status;
        $this->currency = $currency;
        $this->collaboratorId = $collaboratorId;
        $this->fulfillmentId = $fulfillmentId;
        $this->datePaid = $datePaid;
        $this->failureReason = $failureReason;
        $this->dateFailed = $dateFailed;
        $this->waitingReason = $waitingReason;
        $this->dateWaiting = $dateWaiting;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getValue(): int
    {
        return $this->value;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getFulfillmentId(): int
    {
        return $this->fulfillmentId;
    }

    public function getPaidDate(): ?DateTime
    {
        return $this->datePaid;
    }

    /**
     * Why the last automatic attempt to send this payout failed, in the
     * provider's words with anything that looks like a credential masked.
     * Null when no attempt failed, or once the payout has been paid or put
     * back to unpaid.
     *
     * @see \Siren\Fulfillments\Core\Services\PayoutFailureReasonSanitizer
     */
    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }

    /**
     * When the last automatic attempt failed. Null whenever the reason is.
     */
    public function getFailedDate(): ?DateTime
    {
        return $this->dateFailed;
    }

    /**
     * Why the payout waits on its collaborator, as one of
     * {@see \Siren\Fulfillments\Core\Enums\PayoutWaitingReasons}, such as
     * a collaborator with no connected Stripe account. Set only while an
     * automatic attempt is waiting for the collaborator's payout setup.
     * Cleared when the payout is paid, fails for another reason, or is put
     * back to unpaid by hand.
     */
    public function getWaitingReason(): ?string
    {
        return $this->waitingReason;
    }

    /**
     * When the collaborator's wait began. A payout that starts waiting while
     * another of the collaborator's payouts already waits takes that wait's
     * date, so every payout in one wait shares it.
     */
    public function getWaitingDate(): ?DateTime
    {
        return $this->dateWaiting;
    }

    /**
     * Whether the payout is owed but waits for the collaborator to set up the
     * payout method it goes through. It is still unpaid, and every rule for
     * unpaid payouts applies to it.
     */
    public function isWaitingOnCollaborator(): bool
    {
        return $this->status === 'unpaid' && $this->waitingReason !== null && $this->waitingReason !== '';
    }
}
