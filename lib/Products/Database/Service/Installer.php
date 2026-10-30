<?php

namespace Siren\Products\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Products\Database\Service\Datastores\Product\ProductsTable;
use Siren\Products\Database\Service\Datastores\ProductIdentity\ProductIdentitiesTable;
use Siren\Products\Database\Service\Datastores\ProductMergeSuggestion\ProductMergeSuggestionsTable;
use Siren\Products\Database\Service\Datastores\ProductOwner\ProductOwnersTable;
use Siren\Products\Database\Service\Datastores\TransactionDetailProduct\TransactionDetailProductsTable;

/**
 * Creates the product tables on a new install, and on Siren Cloud, which
 * reads its table list from the installers and syncs their columns on every
 * boot. Existing WordPress installs get them from
 * {@see UpgradeRoutines\CreateProductTables}.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * The tables, in the order they are created.
     */
    public const TABLES = [
        ProductsTable::class,
        ProductIdentitiesTable::class,
        ProductOwnersTable::class,
        TransactionDetailProductsTable::class,
        ProductMergeSuggestionsTable::class,
    ];

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return self::TABLES;
    }
}
