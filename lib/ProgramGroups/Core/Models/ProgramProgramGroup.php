<?php

namespace Siren\ProgramGroups\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class ProgramProgramGroup implements DataModel
{
    protected int $programId;
    protected int $groupId;

    public function __construct(
        int $programId,
        int $groupId
    )
    {
        $this->programId = $programId;
        $this->groupId = $groupId;
    }

    /**
     * Returns the unique identifier of the program associated with this program-group binding.
     *
     * @return int The program ID.
     */
    public function getProgramId(): int
    {
        return $this->programId;
    }

    /**
     * Returns the unique identifier of the program group to which this program belongs.
     *
     * @return int The group ID.
     */
    public function getGroupId(): int
    {
        return $this->groupId;
    }

    /**
     * Returns the identity fields for this program-group relationship.
     *
     * @return array
     */
    public function getIdentity(): array
    {
        return ['programId' => $this->programId];
    }
}
