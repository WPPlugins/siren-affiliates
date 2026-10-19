<?php

namespace Siren\Memberships\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One grant row: a membership may access a property. The presence of ANY rows
 * for a membership means it is restricted to exactly those properties; NO rows
 * means unrestricted (every property in the org). Kept as a first-class table
 * so "who can access property X and Y but not Z" is a single SQL query.
 */
final class MembershipProperty implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected int $membershipId;
    protected int $propertyId;

    public function __construct(int $id, int $membershipId, int $propertyId, ?DateTime $createdDate = null)
    {
        $this->id = $id;
        $this->membershipId = $membershipId;
        $this->propertyId = $propertyId;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getMembershipId(): int
    {
        return $this->membershipId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }
}
