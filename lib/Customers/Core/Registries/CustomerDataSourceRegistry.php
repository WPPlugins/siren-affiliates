<?php

namespace Siren\Customers\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * The places Siren keeps something about a shopper, keyed by source id, in
 * the order they were registered.
 *
 * @see \Siren\Customers\Core\Interfaces\CustomerDataSource
 */
class CustomerDataSourceRegistry implements CanSet, CanGet, CanDelete
{
    use WithDelete;
    use WithGet;
    use WithSet;

    /**
     * @return list<string>
     */
    public function getKeys(): array
    {
        return array_keys($this->registry);
    }
}
