<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Programs\Core\Services\SaleRuleSettings;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Services\ConfigListDecoder;
use Siren\Engagements\Core\Services\EngagementExpiryService;
use Siren\Incentives\Core\Handlers\Interceptors\SaveExpirationTime;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\Programs\Core\Models\ProgramPostConversionAction;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `programs` stanza to a recipe export.
 *
 * Emits the full surface the recipe schema accepts on import so a program
 * round-trips through export → import without losing engagement triggers,
 * commission rate, transaction compilers, line-item filters, post-conversion
 * actions, or auto-approve / expiration settings. The basic-six export shape
 * (name/description/incentiveType/incentiveResolverType/status/units) was
 * never enough — a re-imported program lost everything else and had to be
 * rebuilt by hand.
 *
 * Sidecar fields are emitted only when the program actually has them, so
 * an empty program still produces a minimal stanza.
 *
 * A draft stays out of the stanza, because the recipe schema has no draft
 * status, and is named with
 * `RecipeExportRequested::addSkipped('programs', $id, $name, 'draft')`. It
 * still reads every program with `where([])` and tells a draft by its
 * status, so a stanza holding only drafts is left out like an empty one. A
 * sizes-only request counts what the export would hold, so it counts with
 * `countAndWhere([['column' => 'status', 'operator' => '!=', 'value' =>
 * 'draft']])`.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddProgramsToRecipeExport implements CanHandle
{
    /**
     * Programs key their line-item filters on this type id, mirroring the
     * REST PUT path's {@see \Siren\Incentives\Core\Handlers\Interceptors\SaveLineItemFilters}.
     */
    protected const LINE_ITEM_FILTER_TYPE = 'program';

    /**
     * Map an incentive type to the IncentiveConfigDatastore key that holds
     * its scalar amount. Mirrors {@see \Siren\Programs\Service\Services\ProgramSetupService::setupIncentiveConfig}
     * and {@see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::extractIncentiveAmount}
     * so the export emits the same shape the import accepts.
     */
    protected const INCENTIVE_AMOUNT_KEYS = [
        'saleTransactionPercentage' => 'transactionPercent',
        'leadPercentageOfValue' => 'transactionPercent',
        'saleFixedPerTransaction' => 'payoutPerTransaction',
        'saleFixedPerProduct' => 'payoutPerProduct',
        'leadFixedPerConversion' => 'payoutPerConversion',
        'leadFixed' => 'payoutPerLead',
    ];

    public function __construct(
        protected ProgramDatastore $programs,
        protected ProgramEngagementTypeDatastore $engagementTypes,
        protected ProgramTransactionCompilerDatastore $transactionCompilers,
        protected ProgramPostConversionActionDatastore $postConversionActions,
        protected IncentiveConfigDatastore $incentiveConfigs,
        protected ConfigDatastore $configs,
        protected TransactionDetailLineItemTypesDatastore $lineItemTypes,
        protected TransactionDetailMustBeOwnerSettingDatastore $ownership,
        protected ProgramTransactionDetailProductSkuDatastore $skus,
        protected TransactionDetailProductCategoryDatastore $categories,
        protected LoggerStrategy $logger,
        protected ConfigListDecoder $configListDecoder,
        protected EngagementExpiryService $engagementExpiry,
        // Last and optional, so a construction that predates the sale rules still builds.
        protected ?SaleRuleSettings $saleRules = null,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('programs')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('programs', (int) $this->programs->countAndWhere([
                    ['column' => 'status', 'operator' => '!=', 'value' => 'draft'],
                ]));
                return;
            }

            /** @var list<Program> $records */
            $records = $this->programs->where([]);
            $out = [];
            foreach ($records as $program) {
                if ($program->getStatus() === 'draft') {
                    $event->addSkipped('programs', $program->getId(), $program->getName(), 'draft');
                    continue;
                }
                try {
                    $out['program_' . $program->getId()] = $this->buildEntry($program);
                } catch (DatastoreErrorException $e) {
                    // Exported without its rules, a points program would come back with the rule on.
                    $this->logger->logException($e, 'Program ' . $program->getId() . ' was left out of the recipe export, as its sale rules could not be read.');
                    $event->addSkipped('programs', $program->getId(), $program->getName(), 'unreadable');
                }
            }
            // Schema requires the stanza to be a JSON object when present.
            // Empty PHP arrays serialize as JSON arrays, so omit the stanza
            // entirely when there's nothing to emit.
            if ($out !== []) {
                $event->addStanza('programs', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @return array<string, mixed>
     * @throws DatastoreErrorException When its sale rules could not be read.
     */
    protected function buildEntry(Program $program): array
    {
        $entry = [
            'name' => $program->getName(),
            'description' => $program->getDescription(),
            'incentiveType' => $program->getIncentiveType(),
            'incentiveResolverType' => $program->getIncentiveResolverType(),
            'status' => $program->getStatus(),
            'units' => $program->getUnits(),
        ];

        $programId = $program->getId();

        $engagementTypes = $this->buildEngagementTypes($programId);
        if ($engagementTypes !== []) {
            $entry['engagementTypes'] = $engagementTypes;
        }

        $compilers = $this->buildTransactionCompilers($programId);
        if ($compilers !== []) {
            $entry['transactionCompilers'] = $compilers;
        }

        $incentiveArgs = $this->buildIncentiveArgs($program);
        if ($incentiveArgs !== []) {
            $entry['incentiveArgs'] = $incentiveArgs;
        }

        $autoApprove = $this->readAutoApprove($programId);
        if ($autoApprove !== null) {
            $entry['autoApprove'] = $autoApprove;
        }

        $expirationDays = $this->readExpirationDays($programId);
        if ($expirationDays !== null) {
            $entry['expirationDays'] = $expirationDays;
        }

        $activeConversionTypes = $this->readActiveConversionTypes($programId);
        if ($activeConversionTypes !== null) {
            $entry['activeConversionTypes'] = $activeConversionTypes;
        }

        $filters = $this->buildLineItemFilters($programId);
        if ($filters !== []) {
            $entry['lineItemFilters'] = $filters;
        }

        $actions = $this->buildPostConversionActions($programId);
        if ($actions !== []) {
            $entry['postConversionActions'] = $actions;
        }

        $engagementFilters = $this->buildEngagementFilters($programId);
        if ($engagementFilters !== []) {
            $entry['engagementFilters'] = $engagementFilters;
        }

        return $entry + $this->buildSaleRules(SaleRuleSettings::PROGRAM, $programId);
    }

    /**
     * Every registered sale rule as a boolean, keyed by its id, as the
     * program reads it: a rule with no saved value exports its default.
     *
     * @return array<string, bool>
     * @throws DatastoreErrorException When the rules could not be read, so the program is left out.
     */
    protected function buildSaleRules(string $kind, int $ownerId): array
    {
        if ($this->saleRules === null) {
            return [];
        }

        $rules = [];

        foreach ($this->saleRules->ruleIds() as $id) {
            $rules[$id] = $this->saleRules->isOn($kind, $ownerId, $id);
        }

        return $rules;
    }

    /**
     * Reads the program's enabled engagement (customer) filter ids back from the generic
     * `program` config (`engagementFilters` key) — the same storage
     * {@see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::applyEngagementFilters} writes
     * on import. Emitted as a flat id list. Literal coordinates keep this loadable without Plus.
     *
     * @return list<string>
     */
    protected function buildEngagementFilters(int $programId): array
    {
        return $this->configListDecoder->decode(
            $this->configs->getConfigValue('program', (string) $programId, 'engagementFilters', '[]')
        );
    }

    /**
     * Mirrors {@see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::applyEngagementTypes}:
     * import writes the calculation type onto the row and the value/args into the
     * `programEngagementTypeArg` config, so export reads them back from the same place.
     *
     * @return list<array{type: string, value?: int, calculationType?: string, args?: array<string, mixed>}>
     */
    protected function buildEngagementTypes(int $programId): array
    {
        $entries = [];
        try {
            /** @var list<ProgramEngagementType> $rows */
            $rows = $this->engagementTypes->where([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
            foreach ($rows as $row) {
                $entry = ['type' => $row->getEngagementType()];
                $calcType = $row->getCalculationType();

                $args = $this->loadConfigArgs('programEngagementTypeArg', $row->getId());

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
    protected function buildTransactionCompilers(int $programId): array
    {
        try {
            /** @var list<ProgramTransactionCompiler> $rows */
            $rows = $this->transactionCompilers->getProgramTransactionCompilers($programId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return array_map(fn(ProgramTransactionCompiler $row) => $row->getTransactionCompiler(), $rows);
    }

    /**
     * Lead-based incentive type ids that carry a `leadRequalificationDays`
     * window alongside the scalar payout. Mirrors
     * {@see \Siren\Essentials\Core\Incentives\Handlers\Interceptors\SetLeadIncentiveTypeMeta}
     * and {@see \Siren\Recipes\Service\Listeners\CreateRecipePrograms::LEAD_INCENTIVE_TYPES}.
     */
    protected const LEAD_INCENTIVE_TYPES = ['leadFixed', 'leadFixedPerConversion', 'leadPercentageOfValue'];

    /**
     * @return array<string, int|float>
     */
    protected function buildIncentiveArgs(Program $program): array
    {
        $args = [];

        $key = self::INCENTIVE_AMOUNT_KEYS[$program->getIncentiveType()] ?? null;
        if ($key !== null) {
            $value = $this->readIncentiveConfig($program->getId(), $key);
            if ($value !== null) {
                $args[$key] = $value;
            }
        }

        // Lead programs carry a second, independent setting: the requalification
        // window. It rides in incentiveArgs next to payoutPerLead and round-trips
        // through CreateRecipePrograms::applyLeadRequalificationDays.
        if (in_array($program->getIncentiveType(), self::LEAD_INCENTIVE_TYPES, true)) {
            $days = $this->readIncentiveConfig($program->getId(), 'leadRequalificationDays');
            if ($days !== null) {
                $args['leadRequalificationDays'] = $days;
            }
        }

        return $args;
    }

    /**
     * Read a numeric incentive config value, returning null when missing or
     * non-numeric. Centralizes the try/catch so buildIncentiveArgs can pull
     * several keys without repeating the boilerplate.
     */
    protected function readIncentiveConfig(int $programId, string $key): ?int
    {
        try {
            $value = $this->incentiveConfigs->getConfig($programId, $key);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return null;
        }

        if ($value === null || !is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    protected function readAutoApprove(int $programId): ?bool
    {
        try {
            $raw = $this->incentiveConfigs->getConfig($programId, 'autoApprove');
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return null;
        }

        if ($raw === null || $raw === '') {
            return null;
        }

        // Stored as bool-cast-to-string by SetAutoApproveConfig: "1" or "".
        return (bool) $raw;
    }

    /**
     * Reads the expiry the engine enforces, so the export matches it. That is
     * the incentive config `expirationTime`, or the legacy `program` row when
     * only that exists. See {@see EngagementExpiryService::getExpirationSeconds}.
     */
    protected function readExpirationDays(int $programId): ?int
    {
        try {
            $seconds = $this->engagementExpiry->getExpirationSeconds($programId);
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return null;
        }

        if ($seconds === null) {
            return null;
        }

        // Stored in seconds. The recipe schema expresses it in days.
        return intdiv($seconds, SaveExpirationTime::DAY_IN_SECONDS);
    }

    /**
     * @return list<string>|null
     */
    protected function readActiveConversionTypes(int $programId): ?array
    {
        try {
            $raw = $this->incentiveConfigs->getConfig($programId, 'activeConversionTypes');
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            return null;
        }

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        return array_values(array_filter($decoded, 'is_string'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildLineItemFilters(int $programId): array
    {
        $type = self::LINE_ITEM_FILTER_TYPE;

        try {
            $withTypes = $this->lineItemTypes->getLineItemTypes($programId, $type);
            $collaboratorOwned = $this->ownership->getRequiresOwnership($programId, $type);
            $withSkus = $this->skus->getProductSkus($programId, $type);
            $inCategories = $this->categories->getProductCategories($programId, $type);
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
        if (is_array($withSkus) && $withSkus !== []) {
            $filters['withSkus'] = array_values($withSkus);
        }
        if (is_array($inCategories) && $inCategories !== []) {
            $filters['inCategories'] = array_map('strval', array_values($inCategories));
        }

        return $filters;
    }

    /**
     * @return list<array{type: string}>
     */
    protected function buildPostConversionActions(int $programId): array
    {
        try {
            /** @var list<ProgramPostConversionAction> $rows */
            $rows = $this->postConversionActions->getActionsForProgram($programId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return array_map(fn(ProgramPostConversionAction $row) => ['type' => $row->getActionType()], $rows);
    }
}
