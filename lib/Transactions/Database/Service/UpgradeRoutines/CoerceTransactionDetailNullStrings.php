<?php

namespace Siren\Transactions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailsTable;

/**
 * Migrates transactionDetail rows with NULL name or description to empty string,
 * then syncs columns to enforce the NOT NULL DEFAULT '' contract on both columns.
 *
 * Before this routine:
 * - `name` and `description` are nullable VARCHAR(255).
 * - Any NULL value causes a TypeError in TransactionDetail::__construct(),
 *   silently black-holing attribution requests at the REST boundary.
 *
 * After this routine:
 * - All existing NULL name/description rows are coerced to ''.
 * - Both columns are NOT NULL DEFAULT '' (applied via syncColumns).
 *
 * @see \Siren\Transactions\Core\Models\TransactionDetail
 * @see \Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailsTable
 */
class CoerceTransactionDetailNullStrings implements UpgradeRoutine
{
    public function __construct(
        protected QueryBuilder        $queryBuilder,
        protected QueryStrategy       $queryStrategy,
        protected TableUpdateStrategy $tableUpdateStrategy,
        // Migrations operate on the raw table by design — a Datastore would
        // hydrate models, and hydration is exactly what NULL columns break.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected TransactionDetailsTable $table,
        protected LoggerStrategy      $logger
    ) {}

    public static function getTargetVersion(): string
    {
        return '3.3.0';
    }

    public function up(): void
    {
        $nullRows = $this->snapshotNullRows();

        foreach ($nullRows as $row) {
            $updates = [];

            if ($row['name'] === null) {
                $updates['name'] = '';
            }

            if ($row['description'] === null) {
                $updates['description'] = '';
            }

            if (empty($updates)) {
                continue;
            }

            try {
                /** @phpstan-ignore phpnomad.database.scope */
                $this->queryStrategy->update($this->table, ['id' => $row['id']], $updates);
            } catch (DatastoreErrorException $e) {
                // Per-row failure is contained — log and continue so one bad row
                // does not abort the entire migration.
                $this->logger->logException($e);
            }
        }

        try {
            $this->tableUpdateStrategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // Table may not exist yet (fresh install / Plugin Check environment).
            $this->logger->logException($e);
        }
    }

    /**
     * Returns all transactionDetail rows that have a NULL name or description.
     *
     * @return array<int, array{id: int, name: string|null, description: string|null}>
     */
    private function snapshotNullRows(): array
    {
        try {
            /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope */
            $query = $this->queryBuilder
                ->reset()
                ->useTable($this->table)
                ->select('id', 'name', 'description')
                ->from($this->table);

            /** @phpstan-ignore phpnomad.database.scope */
            $rows = $this->queryStrategy->query($query);
        } catch (\Throwable $e) {
            // Table may not exist yet or column already removed — nothing to
            // migrate. LoggerStrategy::logException() takes Exception, so
            // \Error must be wrapped before logging.
            $this->logger->logException(
                $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode(), $e)
            );
            return [];
        } finally {
            /** @phpstan-ignore phpnomad.database.scope */
            $this->queryBuilder->reset();
        }

        $nullRows = [];

        foreach ($rows as $row) {
            if (!isset($row['id'])) {
                continue;
            }

            if ($row['name'] !== null && $row['description'] !== null) {
                continue;
            }

            $nullRows[] = [
                'id'          => (int) $row['id'],
                'name'        => $row['name'] ?? null,
                'description' => $row['description'] ?? null,
            ];
        }

        return $nullRows;
    }
}
