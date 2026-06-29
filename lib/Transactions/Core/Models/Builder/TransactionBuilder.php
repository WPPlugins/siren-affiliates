<?php

namespace Siren\Transactions\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class TransactionBuilder
{
    private ?string $status = null;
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
     * Builds and returns the transaction data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'status' => $this->getStatus(),
            'dateCreated' => $this->getCreatedDate(),
        ]);
    }
}
