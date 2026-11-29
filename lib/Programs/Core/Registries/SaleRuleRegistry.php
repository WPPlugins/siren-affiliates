<?php

namespace Siren\Programs\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * The sale rules, keyed by id.
 *
 * @see \Siren\Programs\Core\Interfaces\SaleRule
 */
class SaleRuleRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithSet;
    use WithGet;
}
