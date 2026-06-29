<?php

namespace Siren\Distributions\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Service\Datastores\DistributorMetricType\DistributorMetricTypesTable;

/**
 * Mirror of {@see \Siren\Programs\Service\UpgradeRoutines\MigrateEngagementValueToCalculation}
 * for the metric side. Snapshots `metricValue` from the old schema BEFORE
 * `syncColumns` drops it, then writes each preserved value as a config
 * arg row under `(type='distributorMetricTypeArg', subtype=<rowId>,
 * configKey='value', value=<oldMetricValue>)`.
 *
 * Sequencing matters: snapshot first, then sync, then write configs.
 * Idempotent in the fresh-install case (empty snapshot → no config
 * writes) and re-run case (setConfig is an upsert).
 */
class MigrateMetricValueToCalculation implements UpgradeRoutine
{
    public function __construct(
        protected QueryBuilder              $queryBuilder,
        protected QueryStrategy             $queryStrategy,
        protected TableUpdateStrategy       $strategy,
        protected DistributorMetricTypesTable $table,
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
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        foreach ($snapshot as $row) {
            try {
                $this->configs->setConfig(
                    'distributorMetricTypeArg',
                    (string) $row['id'],
                    'value',
                    (string) $row['metricValue']
                );
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * @return array<int, array{id: int, metricValue: int|string}>
     */
    private function snapshotExistingValues(): array
    {
        try {
            $query = $this->queryBuilder
                ->reset()
                ->useTable($this->table)
                ->select('id', 'metricValue')
                ->from($this->table);

            $rows = $this->queryStrategy->query($query);
        } catch (\Throwable $e) {
            $this->logger->logException($e);
            return [];
        } finally {
            $this->queryBuilder->reset();
        }

        $snapshot = [];
        foreach ($rows as $row) {
            if (!isset($row['id'], $row['metricValue'])) {
                continue;
            }
            $snapshot[] = [
                'id' => (int) $row['id'],
                'metricValue' => $row['metricValue'],
            ];
        }
        return $snapshot;
    }
}
