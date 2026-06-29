<?php

namespace Siren\Distributions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class Allocation implements DataModel
{
    protected int $distributionId;
    protected int $obligationId;
    protected string $status;

    public function __construct(int $distributionId, int $obligationId, string $status)
    {
        $this->status = $status;
        $this->distributionId = $distributionId;
        $this->obligationId = $obligationId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getDistributionId(): int
    {
        return $this->distributionId;
    }

    /**
     * Retrieves the unique identifier of the obligation associated with this allocation.
     *
     * @return int The obligation ID.
     */
    public function getObligationId(): int
    {
        return $this->obligationId;
    }

    public function getIdentity(): array
    {
        return ['distributionId' => $this->distributionId, 'obligationId' => $this->obligationId];
    }
}