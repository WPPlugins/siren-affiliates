<?php

namespace Siren\Engagements\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Engagement implements DataModel, HasSingleIntIdentity, \Siren\Core\Interfaces\OwnedByCollaborator
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $opportunityId;
    protected int $programId;
    protected int $collaboratorId;
    protected DateTime $createdDate;
    protected int $score;
    protected string $status;

    public function __construct(
        int $id,
        int $opportunityId,
        int $programId,
        int $collaboratorId,
        int $score,
        string $status,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->opportunityId = $opportunityId;
        $this->programId = $programId;
        $this->collaboratorId = $collaboratorId;
        $this->score = $score;
        $this->status = $status;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? $this->createdDate;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    /**
     * Returns the program ID associated with this engagement.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * Returns the score assigned to this engagement.
     *
     * @return int
     */
    public function getScore(): int
    {
        return $this->score;
    }

    /**
     * Returns the current status of this engagement.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }
}