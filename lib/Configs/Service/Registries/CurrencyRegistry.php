<?php

namespace Siren\Configs\Service\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Core\Core\Traits\WithRefillableSet;

class CurrencyRegistry implements CanDelete, CanSet, CanGet
{
    use WithRefillableSet;
    use WithGet;
    use WithDelete;
}