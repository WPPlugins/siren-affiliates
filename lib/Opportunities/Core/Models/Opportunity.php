<?php

namespace Siren\Opportunities\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Opportunity implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    /**
     * Canonical `localType` value for `mappings` rows that anchor to an opportunity. Pairing
     * this with an `externalType` (defined per platform tier — e.g. `'user'` for WP, owned by
     * the WP-application tier) is how Siren expresses "this opportunity is bound to that
     * thing" — the opportunity sits on the local side so the Opportunities domain's existing
     * cleanup paths (delete sweep, merger carry) apply. The `externalType` value itself is
     * platform-specific and lives at the layer that owns the identity protocol; only the
     * local-side `'opportunity'` value is platform-neutral and belongs here.
     */
    public const MAPPING_LOCAL_TYPE = 'opportunity';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    /** Owned by {@see \Siren\Opportunities\Core\Services\OpportunityInvalidationService}; never operator-settable. */
    public const STATUS_INVALID = 'invalid';

    /**
     * The shopper's data was erased at the merchant's request. The record stays,
     * because the merchant's sales and commissions point at it, but nothing
     * finds it again: a browser that still holds its cookie or token starts a
     * new opportunity, so the erased shopper is never linked back to it.
     *
     * Set only by erasure ({@see \Siren\Customers\Core\Interfaces\CustomerDataRequests}). Never operator-settable.
     */
    public const STATUS_ERASED = 'erased';

    protected string $status;
    protected DateTime $lastTriggered;

    public function __construct(
        int       $id,
        string    $status,
        ?DateTime $lastTriggered = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->lastTriggered = $lastTriggered ?? clone $this->modifiedDate;
        $this->status = $status;
    }

    /**
     * Returns the current status of this opportunity.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }


    /**
     * Whether the shopper's data was erased, so nothing may find or extend this opportunity.
     */
    public function isErased(): bool
    {
        return $this->status === self::STATUS_ERASED;
    }

    public function getLastTriggered(): DateTime
    {
        return $this->lastTriggered;
    }
}