<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Services\ConfigListDecoder;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Models\DistributorMetricType;
use Siren\Distributions\Core\Models\DistributorPostAllocationAction;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `distributors` stanza to a recipe export.
 *
 * Emits the full surface the recipe schema accepts on import so a distributor
 * round-trips cleanly: schedule, engagement triggers, transaction compilers,
 * line-item filters, pool-resolver percentage, and post-allocation actions.
 * The basic-six export shape (name/description/distributionResolver/distributionPoolResolver/status/units)
 * was never enough — anything authored in the UI was lost on re-import.
 *
 * Sidecar fields are emitted only when present.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddDistributorsToRecipeExport implements CanHandle
{

    /**
     * Distributors key their line-item filters on this type id, mirroring
     * {@see \Siren\Recipes\Service\Listeners\CreateRecipeDistributors::LINE_ITEM_FILTER_TYPE}
     * and the REST PUT path's
     * {@see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorLineItemFilters}.
     */
    protected const LINE_ITEM_FILTER_TYPE = 'distribution';

    public function __construct(
        protected DistributorDatastore $distributors,
        protected DistributorScheduleStorageService $scheduleStorage,
        protected DistributorMetricTypeDatastore $metricTypes,
        protected DistributionTransactionCompilerDatastore $compilers,
        protected DistributorPostAllocationActionDatastore $postAllocationActions,
        protected ConfigDatastore $configs,
        protected TransactionDetailLineItemTypesDatastore $lineItemTypes,
        protected TransactionDetailMustBeOwnerSettingDatastore $ownership,
        protected ProgramTransactionDetailProductSkuDatastore $skus,
        protected TransactionDetailProductCategoryDatastore $categories,
        protected LoggerStrategy $logger,
        protected ConfigListDecoder $configListDecoder,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('distributors')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('distributors', (int) $this->distributors->countAndWhere([]));
                return;
            }

            /** @var list<Distributor> $records */
            $records = $this->distributors->where([]);
            $out = [];
            foreach ($records as $distributor) {
                $out['distributor_' . $distributor->getId()] = $this->buildEntry($distributor);
            }
            // Schema requires the stanza to be a JSON object when present.
            // Empty PHP arrays serialize as JSON arrays, so omit the stanza
            // entirely when there's nothing to emit.
            if ($out !== []) {
                $event->addStanza('distributors', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildEntry(Distributor $distributor): array
    {
        $entry = [
            'name' => (string) $distributor->getName(),
            'description' => $distributor->getDescription(),
            'distributionResolver' => $distributor->getDistributionResolver(),
            'distributionPoolResolver' => $distributor->getDistributionPoolResolver(),
            'status' => (string) $distributor->getStatus(),
            'units' => $distributor->getUnits(),
        ];

        $distributorId = $distributor->getId();

        $schedule = $this->buildSchedule($distributorId);
        if ($schedule !== []) {
            $entry['schedule'] = $schedule;
        }

        $engagementTypes = $this->buildEngagementTypes($distributorId);
        if ($engagementTypes !== []) {
            $entry['engagementTypes'] = $engagementTypes;
        }

        $compilers = $this->buildTransactionCompilers($distributorId);
        if ($compilers !== []) {
            $entry['transactionCompilers'] = $compilers;
        }

        $poolResolverArgs = $this->buildPoolResolverArgs($distributorId);
        if ($poolResolverArgs !== []) {
            $entry['poolResolverArgs'] = $poolResolverArgs;
        }

        $filters = $this->buildLineItemFilters($distributorId);
        if ($filters !== []) {
            $entry['lineItemFilters'] = $filters;
        }

        $actions = $this->buildPostAllocationActions($distributorId);
        if ($actions !== []) {
            $entry['postAllocationActions'] = $actions;
        }

        $metricFilters = $this->buildMetricFilters($distributorId);
        if ($metricFilters !== []) {
            $entry['metricFilters'] = $metricFilters;
        }

        return $entry;
    }

    /**
     * Reads the distributor's enabled metric (customer) filter ids back from the generic
     * `distributor` config (`metricFilters` key) — the same storage
     * {@see \Siren\Recipes\Service\Listeners\CreateRecipeDistributors::applyMetricFilters} writes
     * on import. Emitted as a flat id list. Literal coordinates keep this loadable without Plus.
     *
     * @return list<string>
     */
    protected function buildMetricFilters(int $distributorId): array
    {
        return $this->configListDecoder->decode(
            $this->configs->getConfigValue('distributor', (string) $distributorId, 'metricFilters', '[]')
        );
    }

    /**
     * @return list<string>
     */
    protected function buildSchedule(int $distributorId): array
    {
        try {
            $schedule = $this->scheduleStorage->getSchedule($distributorId);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return [];
        }

        if ($schedule === null) {
            return [];
        }

        return array_values(array_filter($schedule, 'is_string'));
    }

    /**
     * Mirrors {@see \Siren\Recipes\Service\Listeners\CreateRecipeDistributors::applyEngagementTypes}:
     * import writes the calculation type onto the row and the value/args into the
     * `distributorMetricTypeArg` config, so export reads them back from the same place.
     *
     * @return list<array{type: string, value?: int, calculationType?: string, args?: array<string, mixed>}>
     */
    protected function buildEngagementTypes(int $distributorId): array
    {
        $entries = [];
        try {
            /** @var list<DistributorMetricType> $rows */
            $rows = $this->metricTypes->where([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ]);
            foreach ($rows as $row) {
                $entry = ['type' => $row->getMetricType()];
                $calcType = $row->getCalculationType();

                $args = $this->loadConfigArgs('distributorMetricTypeArg', $row->getId());

                if ($calcType === 'fixed' || $calcType === '') {
                    if (isset($args['value']) && is_numeric($args['value'])) {
                        $entry['value'] = (int) $args['value'];
                    }
                } else {
                    $entry['calculationType'] = $calcType;
                    if ($args !== []) {
                        $entry['args'] = $args;
                    }
                }

                $entries[] = $entry;
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $entries;
    }

    /**
     * Reads the `{type}` config rows keyed by `{rowId}` subtype into a flat
     * key => value map of calculation arguments.
     *
     * @return array<string, mixed>
     */
    protected function loadConfigArgs(string $type, int $rowId): array
    {
        $args = [];
        try {
            $rows = $this->configs->where([
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $rowId],
            ]);
            foreach ($rows as $config) {
                $args[$config->getKey()] = $config->getValue();
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $args;
    }

    /**
     * @return list<string>
     */
    protected function buildTransactionCompilers(int $distributorId): array
    {
        try {
            /** @var list<DistributionTransactionCompiler> $rows */
            $rows = $this->compilers->getDistributionTransactionCompilers($distributorId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return array_map(fn(DistributionTransactionCompiler $row) => $row->getTransactionCompiler(), $rows);
    }

    /**
     * @return array<string, int>
     */
    protected function buildPoolResolverArgs(int $distributorId): array
    {
        try {
            // CreateRecipeDistributors writes percentage as
            // ('distributor', 'poolResolver', (string)$distributorId, (int)$percentage).
            // Read back in the same shape so the round-trip is symmetrical. getConfigValue
            // unwraps the Config model and returns the stored value (or null).
            $value = $this->configs->getConfigValue('distributor', 'poolResolver', (string) $distributorId);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return [];
        }

        if ($value === null || !is_numeric($value)) {
            return [];
        }

        return ['percentage' => (int) $value];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildLineItemFilters(int $distributorId): array
    {
        $type = self::LINE_ITEM_FILTER_TYPE;

        try {
            $withTypes = $this->lineItemTypes->getLineItemTypes($distributorId, $type);
            $collaboratorOwned = $this->ownership->getRequiresOwnership($distributorId, $type);
            $withSkus = $this->skus->getProductSkus($distributorId, $type);
            $inCategories = $this->categories->getProductCategories($distributorId, $type);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $filters = [];
        if ($withTypes !== []) {
            $filters['withTypes'] = array_values($withTypes);
        }
        if ($collaboratorOwned) {
            $filters['collaboratorOwned'] = true;
        }
        if (!empty($withSkus)) {
            $filters['withSkus'] = array_values($withSkus);
        }
        if (!empty($inCategories)) {
            $filters['inCategories'] = array_map('strval', array_values($inCategories));
        }

        return $filters;
    }

    /**
     * @return list<array{type: string}>
     */
    protected function buildPostAllocationActions(int $distributorId): array
    {
        try {
            /** @var list<DistributorPostAllocationAction> $rows */
            $rows = $this->postAllocationActions->getActionsForDistributor($distributorId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return array_map(
            fn(DistributorPostAllocationAction $row) => ['type' => $row->getActionType()],
            $rows
        );
    }
}
