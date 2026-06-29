<?php

namespace Siren\Obligations\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class ObligationBuilder
{
    private ?int $collaboratorId = null;
    private ?string $status = null;
    private ?string $awardType = null;
    private ?int $value = null;
    private ?int $payoutId = null;
    private ?string $createdDate = null;

    public function setCollaboratorId(?int $collaboratorId): self
    {
        $this->collaboratorId = $collaboratorId;
        return $this;
    }

    public function getCollaboratorId(): ?int
    {
        return $this->collaboratorId;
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

    public function setAwardType(?string $awardType): self
    {
        $this->awardType = $awardType;
        return $this;
    }

    public function getAwardType(): ?string
    {
        return $this->awardType;
    }

    public function setValue(?int $value): self
    {
        $this->value = $value;
        return $this;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function setPayoutId(?int $payoutId): self
    {
        $this->payoutId = $payoutId;
        return $this;
    }

    public function getPayoutId(): ?int
    {
        return $this->payoutId;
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
     * Builds and returns the obligation data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'collaboratorId' => $this->getCollaboratorId(),
            'status' => $this->getStatus(),
            'awardType' => $this->getAwardType(),
            'value' => $this->getValue(),
            'payoutId' => $this->getPayoutId(),
            'createdDate' => $this->getCreatedDate(),
        ]);
    }
}
