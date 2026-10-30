<?php

namespace Siren\Customers\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Siren's own record of a customer: a shopper who took part in a merchant's program.
 *
 * It holds no name, email, address or store id. Those, where Siren keeps them
 * at all, live on the customer's {@see CustomerIdentity} rows, one for each
 * store that knows the shopper, and a customer may have none, such as a guest
 * linked to a collaborator by hand. A customer exists only for a shopper who
 * touched Siren data: a sale, a renewal, a lead, a sign-in after a referral,
 * or a merchant's link.
 */
final class Customer implements DataModel, HasSingleIntIdentity, StoreRecord
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    /**
     * @param ?int $mergedIntoId The customer this one was merged into, or null. A merged customer is kept as a pointer so old links still resolve.
     * @param ?DateTime $lastSeenAt When Siren last saw an identity, opportunity or sale of this customer. Retention runs on it.
     */
    public function __construct(
        int $id,
        protected ?int $mergedIntoId,
        protected ?DateTime $lastSeenAt,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getMergedIntoId(): ?int
    {
        return $this->mergedIntoId;
    }

    public function getLastSeenAt(): ?DateTime
    {
        return $this->lastSeenAt;
    }

    public function isMerged(): bool
    {
        return $this->mergedIntoId !== null;
    }
}
