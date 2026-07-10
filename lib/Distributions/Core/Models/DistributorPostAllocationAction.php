<?php

namespace Siren\Distributions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Junction row binding a {@see Distributor} to a registered post-allocation action strategy.
 *
 * Stored as `(distributorId, actionType)` in the `distributor_post_allocation_actions` table
 * with a UNIQUE index on the pair (so each action type binds to a distributor at most once).
 * Twin of {@see \Siren\Programs\Core\Models\ProgramPostConversionAction} on the program side.
 */
final class DistributorPostAllocationAction implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $distributorId;
    protected string $actionType;

    public function __construct(int $id, int $distributorId, string $actionType)
    {
        $this->id = $id;
        $this->distributorId = $distributorId;
        $this->actionType = $actionType;
    }

    public function getDistributorId(): int
    {
        return $this->distributorId;
    }

    public function getActionType(): string
    {
        return $this->actionType;
    }
}
