<?php

namespace Siren\Customers\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A link from a customer to one of their opportunities.
 *
 * A customer owns any number of opportunities. Opportunities are linked, never
 * merged: a merge of two customers moves these rows, and the opportunities and
 * the sales on them stay as they are. An opportunity belongs to at most one
 * customer.
 */
final class CustomerOpportunity implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $customerId The customer.
     * @param int $opportunityId The opportunity.
     * @param ?int $customerIdentityId The identity that tied them, or null for a merchant's link or an import with no identity. A split takes the opportunities that came through the identity it splits off.
     */
    public function __construct(
        int $id,
        protected int $customerId,
        protected int $opportunityId,
        protected ?int $customerIdentityId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getCustomerIdentityId(): ?int
    {
        return $this->customerIdentityId;
    }
}
