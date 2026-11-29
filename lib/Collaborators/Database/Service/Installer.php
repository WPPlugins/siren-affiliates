<?php

namespace Siren\Collaborators\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesTable;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorFields\CollaboratorFieldsTable;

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
            CollaboratorsTable::class,
            // The custom fields a merchant keeps about each collaborator.
            // Before the aliases table, so the tables after it keep their
            // place in the install order.
            CollaboratorFieldsTable::class,
            // Why and since when each membership holds. Before the aliases
            // table, so the tables after it keep their place in the install
            // order.
            \Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldsTable::class,
            CollaboratorAliasesTable::class,
        ];
    }
}
