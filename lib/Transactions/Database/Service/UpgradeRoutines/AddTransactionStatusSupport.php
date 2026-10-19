<?php

namespace Siren\Transactions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;

class AddTransactionStatusSupport implements UpgradeRoutine
{
    protected TransactionsTable $table;
    protected TableUpdateStrategy $strategy;
    protected QueryStrategy $query;

    public function __construct(QueryStrategy $query, TransactionsTable $table, TableUpdateStrategy $strategy)
    {
        $this->query = $query;
        $this->strategy = $strategy;
        $this->table = $table;
    }

    public static function getTargetVersion(): string
    {
        return '1.2.0';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
            $this->query->update($this->table, ['status' => null], ['status' => 'complete']);
        } catch (DatastoreErrorException $e) {
            // Table may not exist yet (e.g., fresh install or Plugin Check environment).
        }
    }
}