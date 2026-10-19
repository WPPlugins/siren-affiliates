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
        protected ?int $heldForProperty = null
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
     * The Property whose migration brought this payout, in a currency that is
     * or could become store credit, while an org admin has not approved that
     * store's imported store credit. The negative of it once the admin
     * rejected it, or null. A migrated payout in a built-in currency the org
     * pays as money is never held.
     */
    public function getHeldForProperty(): ?int
    {
        return $this->heldForProperty;
    }
}
