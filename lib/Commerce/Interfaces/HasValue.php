<?php

namespace Siren\Commerce\Interfaces;

use Siren\Commerce\Models\Amount;

interface HasValue
{
    public function getValue(): Amount;
}