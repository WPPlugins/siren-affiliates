<?php

namespace Siren\Opportunities\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class OpportunityBuilder
{
    private ?string $status = null;
    private ?string $lastTriggered = null;
    private ?string $createdDate = null;

    public function setStatus(?string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setLastTriggered(?string $lastTriggered): self
    {
        $this->lastTriggered = $lastTriggered;
        return $this;
    }

    public function getLastTriggered(): ?string
    {
        return $this->lastTriggered;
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
     * Builds and returns the opportunity data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'status' => $this->getStatus(),
            'lastTriggered' => $this->getLastTriggered(),
            'createdDate' => $this->getCreatedDate(),
        ]);
    }
}
