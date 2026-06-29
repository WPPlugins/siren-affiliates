<?php

namespace Siren\Commerce\Traits;

use Siren\Commerce\Models\Amount;

trait WithValue
{
    protected Amount $value;

    public function getValue(): Amount
    {
        return $this->value;
    }
}