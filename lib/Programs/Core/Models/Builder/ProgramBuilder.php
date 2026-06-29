<?php

namespace Siren\Programs\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class ProgramBuilder
{
    private ?string $name = null;
    private ?string $description = null;
    private ?string $incentiveType = null;
    private ?string $incentiveResolverType = null;
    private ?string $status = 'active';
    private ?string $units = null;

    public function setUnits(?string $units)
    {
        $this->units = $units;

        return $this;
    }

    public function getUnits(): ?string
    {
        return $this->units;
    }

    public function setName(?string $name)
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setDescription(?string $description)
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setIncentiveType(?string $incentiveType)
    {
        $this->incentiveType = $incentiveType;

        return $this;
    }

    public function getIncentiveType(): ?string
    {
        return $this->incentiveType;
    }

    public function setIncentiveResolverType(?string $incentiveResolverType)
    {
        $this->incentiveResolverType = $incentiveResolverType;

        return $this;
    }

    public function getIncentiveResolverType(): ?string
    {
        return $this->incentiveResolverType;
    }

    /**
     * Sets the status for the program being built.
     *
     * @param string|null $status
     * @return $this
     */
    public function setStatus(?string $status)
    {
        $this->status = $status;

        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * Builds and returns the program data as an associative array with null values removed.
     *
     * @return array<string, string>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'incentiveType' => $this->getIncentiveType(),
            'incentiveResolverType' => $this->getIncentiveResolverType(),
            'status' => $this->getStatus(),
            'units' => $this->getUnits(),
        ]);
    }
}