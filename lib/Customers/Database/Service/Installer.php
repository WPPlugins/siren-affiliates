<?php

namespace Siren\Customers\Database\Service;

use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Customers\Database\Service\Datastores\Customer\CustomersTable;
use Siren\Customers\Database\Service\Datastores\CustomerIdentity\CustomerIdentitiesTable;
use Siren\Customers\Database\Service\Datastores\CustomerOpportunity\CustomerOpportunitiesTable;
use Siren\Customers\Database\Service\Datastores\CustomerCollaborator\CustomerCollaboratorsTable;
use Siren\Customers\Database\Service\Datastores\CustomerTransaction\CustomerTransactionsTable;
use Siren\Customers\Database\Service\Datastores\CustomerMergeSuggestion\CustomerMergeSuggestionsTable;

/**
 * Creates the customer tables on a new install, and on Siren Cloud, which
 * reads its table list from the installers and syncs their columns on every
 * boot. Existing WordPress installs get them from
 * {@see UpgradeRoutines\CreateCustomerTables}.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * The customer tables, in the order they are created.
     *
     * @var list<class-string>
     */
    public const TABLES = [
        CustomersTable::class,
        CustomerIdentitiesTable::class,
        CustomerOpportunitiesTable::class,
        CustomerCollaboratorsTable::class,
        CustomerTransactionsTable::class,
        CustomerMergeSuggestionsTable::class,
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
