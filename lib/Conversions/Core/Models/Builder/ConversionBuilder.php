<?php

namespace Siren\Conversions\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class ConversionBuilder
{
    private ?int $engagementId = null;
    private ?string $type = null;
    private ?int $transactionId = null;
    private ?string $status = null;
    private ?int $obligationId = null;
    private ?string $createdDate = null;

    public function setEngagementId(?int $engagementId): self
    {
        $this->engagementId = $engagementId;
        return $this;
    }

    public function getEngagementId(): ?int
    {
        return $this->engagementId;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;
        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setTransactionId(?int $transactionId): self
    {
        $this->transactionId = $transactionId;
        return $this;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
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

    public function setObligationId(?int $obligationId): self
    {
        $this->obligationId = $obligationId;
        return $this;
    }

    public function getObligationId(): ?int
    {
        return $this->obligationId;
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
     * Builds and returns the conversion data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'engagementId' => $this->getEngagementId(),
            'type' => $this->getType(),
            'transactionId' => $this->getTransactionId(),
            'status' => $this->getStatus(),
            'obligationId' => $this->getObligationId(),
            'createdDate' => $this->getCreatedDate(),
        ]);
    }
}
