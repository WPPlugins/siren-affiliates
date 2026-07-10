<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that creates distributors from a recipe payload, including the
 * sidecar configuration the REST-side DistributorActionEvent interceptors
 * normally persist.
 *
 * Covers the core distributor row (name, description, resolvers, units,
 * status), the schedule, engagement types (as metric types), transaction
 * compilers, the pool-resolver percentage, and line-item filters.
 *
 * distributionArgs is schema-accepted but not consumed today. No
 * distribution resolver ships that reads args, so there's nothing to
 * validate a storage shape against. The schema keeps the door open;
 * storage lands when a resolver actually needs it.
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 * @see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorMetricTypes
 * @see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorTransactionCompilers
 * @see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorRevenuePercentage
 * @see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorLineItemFilters
 */
class CreateRecipeDistributors implements CanHandle
{
    /**
     * Line-item filters share the 'distribution' type key with the REST
     * interceptor so both writers land in the same row-set.
     */
    protected const LINE_ITEM_FILTER_TYPE = 'distribution';

    public function __construct(
        protected DistributorDatastore $distributorDatastore,
        protected DistributorScheduleStorageService $scheduleStorage,
        protected DistributorMetricTypeDatastore $metricTypeDatastore,
        protected DistributionTransactionCompilerDatastore $compilerDatastore,
        protected ConfigDatastore $configs,
        protected TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore,
        protected TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore,
        protected ProgramTransactionDetailProductSkuDatastore $skuDatastore,
        protected TransactionDetailProductCategoryDatastore $categoryDatastore,
        protected DistributorPostAllocationActionDatastore $postAllocationActions,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('distributors')) {
            return;
        }

        $payload = $event->getPayload();

        foreach ($payload->getDistributors() as $key => $distributorData) {
            try {
                $distributor = $this->distributorDatastore->create([
                    'name' => Arr::get($distributorData, 'name', ''),
                    'description' => Arr::get($distributorData, 'description', ''),
                    'distributionResolver' => Arr::get($distributorData, 'distributionResolver', ''),
                    'distributionPoolResolver' => Arr::get($distributorData, 'distributionPoolResolver', ''),
                    'status' => Arr::get($distributorData, 'status', 'active'),
                    'units' => Arr::get($distributorData, 'units', 'currency'),
                ]);

                $distributorId = $distributor->getId();

                $this->applySchedule($distributorId, $distributorData);
                $this->applyEngagementTypes($distributorId, $distributorData);
                $this->applyTransactionCompilers($distributorId, $distributorData);
                $this->applyPoolResolverArgs($distributorId, $distributorData);
                $this->applyLineItemFilters($distributorId, $distributorData);
                $this->applyPostAllocationActions($distributorId, $distributorData);
                $this->applyMetricFilters($distributorId, $distributorData);

                $event->addCreatedDistributor($key, $distributor);
                $event->reportProgress('distributors', 1);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * @param array<mixed> $distributorData
     */
    protected function applySchedule(int $distributorId, array $distributorData): void
    {
        $schedule = Arr::get($distributorData, 'schedule');
        if (!empty($schedule) && is_array($schedule)) {
            $this->scheduleStorage->setSchedule($distributorId, $schedule);
        }
    }

    /**
     * Creates DistributorMetricType rows from the recipe, supporting custom
     * calculationType and per-entry args. Falls back to 'fixed' calculation
     * with a 'value' arg when calculationType is omitted.
     *
     * @param array<mixed> $distributorData
     * @see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::applyEngagementTypes
     */
    protected function applyEngagementTypes(int $distributorId, array $distributorData): void
    {
        $engagementTypes = Arr::get($distributorData, 'engagementTypes');
        if (!is_array($engagementTypes)) {
            return;
        }

        try {
            $this->metricTypeDatastore->deleteWhere([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ]);

            foreach ($engagementTypes as $entry) {
                if (!is_array($entry) || !isset($entry['type']) || !is_string($entry['type']) || $entry['type'] === '') {
                    continue;
                }

                $calculationType = isset($entry['calculationType']) && is_string($entry['calculationType'])
                    ? $entry['calculationType']
                    : 'fixed';

                /** @var \Siren\Distributions\Core\Models\DistributorMetricType $row */
                $row = $this->metricTypeDatastore->create([
                    'distributorId' => $distributorId,
                    'metricType' => $entry['type'],
                    'calculationType' => $calculationType,
                ]);

                $this->writeMetricTypeArgs($row->getId(), $entry, $calculationType);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Writes calculation args for a DistributorMetricType row. For 'fixed'
     * types, writes the 'value' arg. For other types (e.g. cascade), writes
     * all entries from the recipe's 'args' object.
     *
     * @param array<mixed> $entry
     */
    protected function writeMetricTypeArgs(int $rowId, array $entry, string $calculationType): void
    {
        $subtype = (string) $rowId;

        if ($calculationType === 'fixed') {
            $value = isset($entry['value']) && is_numeric($entry['value'])
                ? (int) $entry['value']
                : 1;
            $this->configs->setConfig('distributorMetricTypeArg', $subtype, 'value', (string) $value);
            return;
        }

        $args = $entry['args'] ?? null;
        if (!is_array($args)) {
            return;
        }

        foreach ($args as $argKey => $argValue) {
            if (!is_string($argKey) || $argKey === '' || !is_scalar($argValue)) {
                continue;
            }
            $this->configs->setConfig('distributorMetricTypeArg', $subtype, $argKey, (string) $argValue);
        }
    }

    /**
     * Mirrors SaveDistributorTransactionCompilers. The underlying column is
     * 'distributionId' rather than 'distributorId'. Legacy naming carried
     * over from the WordPress admin path.
     *
     * @param array<mixed> $distributorData
     */
    protected function applyTransactionCompilers(int $distributorId, array $distributorData): void
    {
        $compilers = Arr::get($distributorData, 'transactionCompilers');
        if (!is_array($compilers)) {
            return;
        }

        try {
            $this->compilerDatastore->deleteWhere([
                ['column' => 'distributionId', 'operator' => '=', 'value' => $distributorId],
            ]);

            foreach ($compilers as $compiler) {
                if (!is_string($compiler) || $compiler === '') {
                    continue;
                }

                $this->compilerDatastore->create([
                    'distributionId' => $distributorId,
                    'transactionCompiler' => $compiler,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persist the pool resolver's args. Today only revenueSinceLastDistribution
     * consumes args, and only 'percentage' is recognized. Writes go to the
     * same per-distributor config key that {@see \Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorRevenuePercentage}
     * uses, so parallel imports with different percentages on different
     * distributors don't clobber each other.
     *
     * @param array<mixed> $distributorData
     */
    protected function applyPoolResolverArgs(int $distributorId, array $distributorData): void
    {
        $args = Arr::get($distributorData, 'poolResolverArgs');
        if (!is_array($args)) {
            return;
        }

        $percentage = $args['percentage'] ?? null;
        if (!is_numeric($percentage)) {
            return;
        }

        try {
            $this->configs->setConfig(
                'distributor',
                'poolResolver',
                (string) $distributorId,
                (int) $percentage,
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Mirrors SaveDistributorLineItemFilters. Four independent datastores
     * each keyed on (distributorId, 'distribution') handle one filter axis:
     * line-item types, ownership flag, SKUs, and categories. Missing /
     * empty entries clear the corresponding filter so re-apply is
     * idempotent.
     *
     * @param array<mixed> $distributorData
     */
    protected function applyLineItemFilters(int $distributorId, array $distributorData): void
    {
        $filters = Arr::get($distributorData, 'lineItemFilters');
        if (!is_array($filters)) {
            return;
        }

        $type = self::LINE_ITEM_FILTER_TYPE;

        try {
            $withTypes = $filters['withTypes'] ?? null;
            if (is_array($withTypes) && $withTypes !== []) {
                $this->lineItemTypesDatastore->setLineItemTypes(
                    $distributorId,
                    $type,
                    array_values(array_filter($withTypes, 'is_string')),
                );
            } else {
                $this->lineItemTypesDatastore->deleteLineItemTypes($distributorId, $type);
            }

            $collaboratorOwned = $filters['collaboratorOwned'] ?? null;
            if ($collaboratorOwned === true) {
                $this->ownershipDatastore->setRequiresOwnership($distributorId, $type, true);
            } else {
                $this->ownershipDatastore->deleteRequiresOwnership($distributorId, $type);
            }

            $withSkus = $filters['withSkus'] ?? null;
            if (is_array($withSkus) && $withSkus !== []) {
                $this->skuDatastore->setProductSkus(
                    $distributorId,
                    $type,
                    array_values(array_filter($withSkus, 'is_string')),
                );
            } else {
                $this->skuDatastore->deleteProductSkus($distributorId, $type);
            }

            $inCategories = $filters['inCategories'] ?? null;
            if (is_array($inCategories) && $inCategories !== []) {
                $this->categoryDatastore->setProductCategories(
                    $distributorId,
                    $type,
                    array_map('strval', array_values($inCategories)),
                );
            } else {
                $this->categoryDatastore->deleteProductCategories($distributorId, $type);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persists the post-allocation action strategies declared on the recipe distributor.
     *
     * Recipe action shape is `{type: string}` only. Concrete action strategies own any
     * additional configuration via their own properly-structured datastores.
     *
     * Delete-then-rewrite for idempotency, mirroring the engagement-types and
     * transaction-compilers paths above.
     *
     * @param array<mixed> $distributorData
     */
    protected function applyPostAllocationActions(int $distributorId, array $distributorData): void
    {
        $actions = Arr::get($distributorData, 'postAllocationActions');
        if (!is_array($actions)) {
            return;
        }

        try {
            $this->postAllocationActions->deleteWhere([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ]);

            foreach ($actions as $entry) {
                if (!is_array($entry) || !isset($entry['type']) || !is_string($entry['type']) || $entry['type'] === '') {
                    continue;
                }

                $this->postAllocationActions->create([
                    'distributorId' => $distributorId,
                    'actionType' => $entry['type'],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persists the metric (customer) filters a recipe distributor opts into. Stored as a JSON
     * id list under the generic `distributor` config type / `metricFilters` key — the storage
     * contract owned by the Plus interceptor
     * {@see \Siren\Plus\Core\Metrics\Handlers\Interceptors\SaveDistributorMetricFilters}.
     *
     * Literals are used (not the Plus constants) so this core listener stays loadable on tiers
     * that strip `lib/Plus`. An id with no registered filter is harmless. Accepts both the flat
     * string and `{type: string}` shapes for recipe round-trip parity.
     *
     * @param array<mixed> $distributorData
     */
    protected function applyMetricFilters(int $distributorId, array $distributorData): void
    {
        $filters = Arr::get($distributorData, 'metricFilters');
        if (!is_array($filters)) {
            return;
        }

        $ids = [];
        foreach ($filters as $entry) {
            if (is_string($entry) && $entry !== '') {
                $ids[$entry] = true;
            } elseif (is_array($entry) && isset($entry['type']) && is_string($entry['type']) && $entry['type'] !== '') {
                $ids[$entry['type']] = true;
            }
        }

        try {
            $this->configs->setConfig('distributor', (string) $distributorId, 'metricFilters', json_encode(array_keys($ids)));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
