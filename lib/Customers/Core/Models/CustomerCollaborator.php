<?php

namespace Siren\Customers\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A lifetime link between a customer and a collaborator.
 *
 * A customer can be linked to several collaborators, as lifetime bindings
 * already allow. Each linked collaborator earns on the customer's later sales
 * where a program pays lifetime commissions.
 */
final class CustomerCollaborator implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $customerId The customer.
     * @param int $collaboratorId The collaborator.
     */
    public function __construct(
        int $id,
        protected int $customerId,
        protected int $collaboratorId,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }
}
