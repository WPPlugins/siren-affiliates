<?php

namespace Siren\Properties\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Properties\Service\Datastores\ConnectedSiteState\ConnectedSiteStatesTable;
use Siren\Properties\Service\Datastores\ConnectedStoreProduct\ConnectedStoreProductsTable;
use Siren\Properties\Service\Datastores\CustomCurrencyProperty\CustomCurrencyPropertiesTable;
use Siren\Properties\Service\Datastores\MigrationWindow\MigrationWindowsTable;
use Siren\Properties\Service\Datastores\StoreCollaborator\StoreCollaboratorsTable;
use Siren\Properties\Service\Datastores\ProgramProperty\ProgramPropertiesTable;
use Siren\Properties\Service\Datastores\Property\PropertiesTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            PropertiesTable::class,
            ProgramPropertiesTable::class,
            ConnectedSiteStatesTable::class,
            MigrationWindowsTable::class,
            CustomCurrencyPropertiesTable::class,
            ConnectedStoreProductsTable::class,
            StoreCollaboratorsTable::class,
        ];
    }
}
