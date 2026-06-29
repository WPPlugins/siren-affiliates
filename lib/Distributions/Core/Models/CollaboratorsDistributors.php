<?php

namespace Siren\Distributions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class CollaboratorsDistributors implements DataModel
{
    protected int $collaboratorId;
    protected int $distributorId;

    public function __construct(
        int $collaboratorId,
        int $distributorId
    )
    {
        $this->collaboratorId = $collaboratorId;
        $this->distributorId = $distributorId;
    }

    /**
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * @return int
     */
    public function getDistributorId(): int
    {
        return $this->distributorId;
    }

    public function getIdentity(): array
    {
        return ['collaboratorId' => $this->collaboratorId, 'distributorId' => $this->distributorId];
    }
}
