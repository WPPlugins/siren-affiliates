<?php

namespace Siren\ProgramGroups\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class ProgramGroupBuilder
{
    private ?string $name = null;
    private ?string $description = null;
    private ?string $sorter = null;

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

    public function setSorter(?string $sorter): self
    {
        $this->sorter = $sorter;
        return $this;
    }

    public function getSorter(): ?string
    {
        return $this->sorter;
    }

    /**
     * Builds and returns the program group data as an associative array with null values removed.
     *
     * @return array<string, string>
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'sorter' => $this->getSorter(),
        ]);
    }
}
