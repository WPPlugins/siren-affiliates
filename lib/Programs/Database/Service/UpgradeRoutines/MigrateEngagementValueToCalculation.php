<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Database\Service\Datastores\ProgramEngagementType\ProgramEngagementTypesTable;
use Siren\Core\Support\RetiredColumns;

/**
 * Migrates programEngagementType rows from the old static-value shape
 * to the new calculation-strategy shape.
 *
 * Before this routine: rows have an `engagementValue` BIGINT column
 * storing the per-engagement point award.
 *
 * After this routine:
 * - The table has `calculationType` (default 'fixed') and no
 *   `engagementValue` column ({@see RetiredColumns} drops the old / adds new).
 * - For every pre-existing row, one `wp_siren_configs` row is written
 *   `(type='programEngagementTypeArg', subtype=<rowId>,
 *   configKey='value', value=<oldEngagementValue>)` — preserving the
 *   per-engagement point value under the new args storage.
 *
 * Sequencing matters: row snapshot is read via raw QueryBuilder BEFORE
 * {@see RetiredColumns} drops the old column. After sync, config rows are
 * written. The routine is idempotent in the fresh-install case (empty
 * snapshot → no config writes) and in the re-run case (setConfig is an
 * upsert).
 */
class MigrateEngagementValueToCalculation implements UpgradeRoutine
{
    public function __construct(
        protected QueryBuilder              $queryBuilder,
        protected QueryStrategy             $queryStrategy,
        protected TableUpdateStrategy       $strategy,
        protected ProgramEngagementTypesTable $table,
        protected ConfigDatastore           $configs,
        protected LoggerStrategy            $logger
    ) {}

    public static function getTargetVersion(): string
    {
        // Routines run only when the target exceeds the stored version, which
        // tracks the live plugin version on the 3.x line. The target must sit
        // on that scheme so the routine is selected on a 3.2.x -> 3.3.0 upgrade.
        return '3.3.0';
    }

    public function up(): void
    {
        $snapshot = $this->snapshotExistingValues();

        try {
            RetiredColumns::sync($this->strategy, $this->table);
        } catch (DatastoreErrorException $e) {
            // Table may not exist yet (fresh install / Plugin Check env).
            // No data to migrate either, so just bail.
            $this->logger->logException($e);
            return;
        }

        foreach ($snapshot as $row) {
            try {
                $this->configs->setConfig(
                    'programEngagementTypeArg',
                    (string) $row['id'],
                    'value',
                    (string) $row['engagementValue']
                );
            } catch (DatastoreErrorException $e) {
                // Per-row failure is contained — log and move on so one
                // bad row doesn't abort the full migration.
                $this->logger->logException($e);
            }
        }
    }

    /**
     * @return array<int, array{id: int, engagementValue: int|string}>
     */
    private function snapshotExistingValues(): array
    {
        try {
            $query = $this->queryBuilder
                ->reset()
                ->useTable($this->table)
                ->select('id', 'engagementValue')
                ->from($this->table);

            $rows = $this->queryStrategy->query($query);
        } catch (\Throwable $e) {
            // Old column may already be gone (re-run, fresh install) — no
            // snapshot needed in that case.
            $this->logger->logException($e);
            return [];
        } finally {
            $this->queryBuilder->reset();
        }

        $snapshot = [];
        foreach ($rows as $row) {
            if (!isset($row['id'], $row['engagementValue'])) {
                continue;
            }
            $snapshot[] = [
                'id' => (int) $row['id'],
                'engagementValue' => $row['engagementValue'],
            ];
        }
        return $snapshot;
    }
}
