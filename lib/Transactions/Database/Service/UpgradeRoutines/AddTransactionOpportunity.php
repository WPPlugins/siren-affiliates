<?php

namespace Siren\Transactions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Core\Interfaces\UniqueIndexSyncStrategy;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;

/**
 * Adds the `opportunityId` column and the two indexes the transactions table
 * gained when Siren started recording every sale (Conversation 9842):
 *
 *  - {@see TransactionsTable::OPPORTUNITY_INDEX}, the tenant and the
 *    opportunity, which finds the sales recorded on an opportunity.
 *  - {@see TransactionsTable::STORE_DATE_INDEX}, the tenant, the Property
 *    and the date, which a store's list and a period total read.
 *
 * A fresh install gets all three from CREATE TABLE. An existing table needs
 * two steps, because the framework's column sync does not manage indices:
 *
 *  1. {@see TableUpdateStrategy::syncColumns()} adds the column, NULL on
 *     every existing row. A sale recorded before this kept no opportunity.
 *  2. {@see UniqueIndexSyncStrategy::addIndexIfMissing()} adds each index
 *     when it is missing. Both are plain, so no existing row can refuse them.
 *
 * Safe to run more than once. WordPress runs it through its versioned
 * upgrades. The SaaS has no version gate and runs it on every boot, after its
 * column sync.
 */
class AddTransactionOpportunity implements UpgradeRoutine
{
    public function __construct(
        // The column and index sync work on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected TransactionsTable $table,
        protected TableUpdateStrategy $strategy,
        protected UniqueIndexSyncStrategy $indexSync
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick up the column and the indexes from the definition.
            return;
        }

        /** @var Index $index */
        foreach ($this->table->getIndices() as $index) {
            if (in_array($index->getName(), [TransactionsTable::OPPORTUNITY_INDEX, TransactionsTable::STORE_DATE_INDEX], true)) {
                // The columns as the table defines them, so the index added
                // here is the one a fresh install creates. On the SaaS they
                // lead with orgId, and the date index carries propertyId.
                $this->indexSync->addIndexIfMissing($this->table->getName(), (string) $index->getName(), $index->getColumns());
            }
        }
    }
}
