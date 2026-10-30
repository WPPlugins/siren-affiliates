<?php

namespace Siren\Customers\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A link from a sale to the customer the store named on it, and the identity
 * the store named them by.
 *
 * A sale has one customer. Erasure removes these rows and keeps the sale.
 */
final class CustomerTransaction implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $transactionId The sale.
     * @param int $customerId The customer.
     * @param ?int $customerIdentityId The identity the store named, or null when the sale named none.
     */
    public function __construct(
        int $id,
        protected int $transactionId,
        protected int $customerId,
        protected ?int $customerIdentityId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getTransactionId(): int
    {
        return $this->transactionId;
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getCustomerIdentityId(): ?int
    {
        return $this->customerIdentityId;
    }
}
