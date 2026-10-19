<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One eligibility row: a program may run on a property. This is a SEPARATE
 * dimension from an engagement's origin property — a program can span many
 * properties (multi-channel), and this sidecar declares which ones. NO rows for
 * a program means it runs on every property in the org (unscoped).
 *
 * The pair (program eligibility here, engagement origin on the data row) is what
 * lets programs calculate multi-channel while each contributing engagement stays
 * bound to the single property it originated from.
 */
final class ProgramProperty implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected int $programId;
    protected int $propertyId;

    public function __construct(int $id, int $programId, int $propertyId, ?DateTime $createdDate = null)
    {
        $this->id = $id;
        $this->programId = $programId;
        $this->propertyId = $propertyId;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }
}
