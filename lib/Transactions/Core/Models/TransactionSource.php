<?php

namespace Siren\Transactions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleStringIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleStringIdentity;

class TransactionSource implements DataModel, HasSingleStringIdentity
{
    use WithSingleStringIdentity;

    protected string $name;

    /**
     * @param string $id The unique source type identifier (e.g., 'wc_order')
     * @param string $name The human-readable display name (e.g., 'WooCommerce')
     */
    public function __construct(string $id, string $name)
    {
        $this->id = $id;
        $this->name = $name;
    }

    /**
     * Returns the display name for this transaction source.
     *
     * @return string
     * @see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor::extractName()
     */
    public function getName(): string
    {
        return $this->name;
    }
}
