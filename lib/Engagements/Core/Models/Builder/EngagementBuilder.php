<?php

namespace Siren\Engagements\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class EngagementBuilder
{
    private ?int $opportunityId = null;
    private ?int $programId = null;
    private ?int $collaboratorId = null;
    private ?int $score = null;
    private ?string $status = null;
    private ?string $createdDate = null;

    public function setOpportunityId(?int $opportunityId): self
    {
        $this->opportunityId = $opportunityId;
        return $this;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function setProgramId(?int $programId): self
    {
        $this->programId = $programId;
        return $this;
    }

    public function getProgramId(): ?int
    {
        return $this->programId;
    }

    public function setCollaboratorId(?int $collaboratorId): self
    {
        $this->collaboratorId = $collaboratorId;
        return $this;
    }

    public function getCollaboratorId(): ?int
    {
        return $this->collaboratorId;
    }

    public function setScore(?int $score): self
    {
        $this->score = $score;
        return $this;
    }

    public function getScore(): ?int
    {
        return $this->score;
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setCreatedDate(?string $createdDate): self
    {
        $this->createdDate = $createdDate;
        return $this;
    }

    public function getCreatedDate(): ?string
    {
        return $this->createdDate;
    }

    /**
     * Builds and returns the engagement data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'opportunityId' => $this->getOpportunityId(),
            'programId' => $this->getProgramId(),
            'collaboratorId' => $this->getCollaboratorId(),
            'score' => $this->getScore(),
            'status' => $this->getStatus(),
            'createdDate' => $this->getCreatedDate(),
        ]);
    }
}
