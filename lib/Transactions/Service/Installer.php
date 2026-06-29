<?php

namespace Siren\Transactions\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Transactions\Service\Datastores\Transaction\TransactionsTable;
use Siren\Transactions\Service\Datastores\TransactionDetail\TransactionDetailsTable;
use Siren\Transactions\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributesTable;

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
            TransactionsTable::class,
            TransactionDetailsTable::class,
            TransactionDetailAttributesTable::class,
        ];
    }
}