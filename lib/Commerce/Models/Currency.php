<?php

namespace Siren\Commerce\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleStringIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleStringIdentity;

class Currency implements DataModel, HasSingleStringIdentity
{
    use WithSingleStringIdentity;

    protected string $symbol;
    protected string $position;

    public function __construct(string $id, string $symbol, string $position = 'before')
    {
        $this->id = $id;
        $this->symbol = $symbol;
        $this->position = $position;
    }

    public function getPosition(): string
    {
        return $this->position;
    }

    /**
     * Returns the currency symbol.
     *
     * @return string The currency symbol (e.g., '$', '€', '£').
     */
    public function getSymbol(): string
    {
        return $this->symbol;
    }
}