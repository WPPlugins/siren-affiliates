<?php

namespace Siren\Transactions\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class TransactionDetailBuilder
{
    private ?int $transactionId = null;
    private ?string $name = null;
    private ?string $description = null;
    private ?string $type = null;
    private ?int $value = null;
    private ?int $quantity = null;
    private ?string $units = null;
    private array $attributes = [];

    public function setTransactionId(?int $transactionId): self
    {
        $this->transactionId = $transactionId;
        return $this;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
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

    public function setValue(?int $value): self
    {
        $this->value = $value;
        return $this;
    }

    public function getValue(): ?int
    {
        return $this->value;
    }

    public function setQuantity(?int $quantity): self
    {
        $this->quantity = $quantity;
        return $this;
    }

    public function getQuantity(): ?int
    {
        return $this->quantity;
    }

    public function setUnits(?string $units): self
    {
        $this->units = $units;
        return $this;
    }

    public function getUnits(): ?string
    {
        return $this->units;
    }

    /**
     * Sets attributes for this transaction detail.
     *
     * @param array<string, mixed> $attributes
     * @return self
     */
    public function setAttributes(array $attributes): self
    {
        $this->attributes = $attributes;
        return $this;
    }

    /**
     * Adds a single attribute to this transaction detail.
     *
     * @param string $key
     * @param mixed $value
     * @return self
     */
    public function addAttribute(string $key, $value): self
    {
        $this->attributes[$key] = $value;
        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Builds and returns the transaction detail data as an associative array with null values removed.
     *
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $data = Arr::whereNotNull([
            'transactionId' => $this->getTransactionId(),
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'type' => $this->getType(),
            'value' => $this->getValue(),
            'quantity' => $this->getQuantity(),
            'units' => $this->getUnits(),
        ]);

        if (!empty($this->attributes)) {
            $data['attributes'] = $this->attributes;
        }

        return $data;
    }
}
