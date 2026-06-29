<?php

namespace Siren\ProgramGroups\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class ProgramGroup implements DataModel
{
    use WithSingleIntIdentity;

    protected string $name;
    protected string $description;
    protected string $sorter;

    public function __construct(int $id, string $name, string $description, string $sorter)
    {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        $this->sorter = $sorter;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Returns the identifier of the sorting strategy used to resolve program priority within this group.
     *
     * @return string The sorter strategy identifier (e.g., 'oldestBindingWins', 'newestBindingWins').
     */
    public function getSorter(): string
    {
        return $this->sorter;
    }
}
