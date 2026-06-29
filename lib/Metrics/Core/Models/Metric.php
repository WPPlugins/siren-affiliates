<?php

namespace Siren\Metrics\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Metric implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $collaboratorId;
    protected int $distributorId;
    protected int $score;
    protected string $type;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        int       $distributionId,
        int       $score,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
        $this->collaboratorId = $collaboratorId;
        $this->distributorId = $distributionId;
        $this->score = $score;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getDistributionId(): int
    {
        return $this->distributorId;
    }

    /**
     * Retrieves the numeric score value for this metric.
     *
     * @return int The score value.
     */
    public function getScore(): int
    {
        return $this->score;
    }
}