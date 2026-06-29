<?php

namespace Siren\Fulfillments\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class PayoutBuilder
{
    private ?int $value = null;
    private ?string $currency = null;
    private ?string $status = null;
    private ?int $collaboratorId = null;
    private ?int $fulfillmentId = null;
    private ?string $datePaid = null;
    private ?string $createdDate = null;

    public function setValue(?int $value): self
    {
        $this->value = $value;
        return $this;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function setCurrency(?string $currency): self
    {
        $this->currency = $currency;
        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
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

    public function setCollaboratorId(?int $collaboratorId): self
    {
        $this->collaboratorId = $collaboratorId;
        return $this;
    }

    public function getCollaboratorId(): ?int
    {
        return $this->collaboratorId;
    }

    public function setFulfillmentId(?int $fulfillmentId): self
    {
        $this->fulfillmentId = $fulfillmentId;
        return $this;
    }

    public function getFulfillmentId(): ?int
    {
        return $this->fulfillmentId;
    }

    public function setDatePaid(?string $datePaid): self
    {
        $this->datePaid = $datePaid;
        return $this;
    }

    public function getDatePaid(): ?string
    {
        return $this->datePaid;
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
     * Builds and returns the payout data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'value' => $this->getValue(),
            'currency' => $this->getCurrency(),
            'status' => $this->getStatus(),
            'collaboratorId' => $this->getCollaboratorId(),
            'fulfillmentId' => $this->getFulfillmentId(),
            'datePaid' => $this->getDatePaid(),
            'createdDate' => $this->getCreatedDate(),
        ]);
    }
}
