<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Programs\Core\Exceptions\SaleRulesNotSaved;
use Siren\Programs\Core\Services\SaleRuleSettings;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Incentives\Core\Handlers\Interceptors\SaveExpirationTime;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Models\Builder\ProgramBuilder;
use Siren\Programs\Core\Services\ProgramStatusTransitions;
use Siren\Programs\Service\Services\ProgramSetupService;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
use Siren\Core\Support\LoggableThrowable;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Models\RecipePayload;

/**
 * Handler that creates programs from a recipe payload.
 *
 * Listens for RecipeApplyRequested events and creates each program defined
 * in the recipe payload, then wires up the full sidecar configuration the
 * schema accepts: engagement types (with calculation-type-specific arguments),
 * transaction compilers, the scalar incentive amount, line-item filters,
 * post-conversion actions, the auto-approve flag, and the engagement-expiration
 * window.
 *
 * Each program's status goes through the same rules as the create route.
 * Inside the program's unit of work it asks ProgramStatusGuard about the
 * status the recipe gives. A program the recipe asks to be live that isn't
 * ready is created as `draft` instead, and recorded on the event as
 * `drafted` with the missing keys (RecipeApplyRequested::recordProgramResult()).
 * It calls ProgramStatusWriter::created() with the status it wrote, in the
 * same unit, ordered as the create route orders it. For `draft`, whether the
 * recipe sent it or the readiness check chose it, that writes the `notYetLive`
 * mark right after the insert, so the program comes back from the trash as a
 * draft. For `active` or `inactive` it runs last, after every setting is
 * written, and announces the program once the unit is saved. On WordPress
 * that means `program.created` goes out only once the whole program is
 * written. When a write fails after the insert and no transaction undoes it,
 * the listener deletes the program, marking a live one as never live first.
 * When the mark can't be
 * written, the whole program is undone and reported as not created, like
 * any other failed write. On Siren Cloud its unit of work undoes the insert.
 * On WordPress, where UnitOfWork::isActive() is false, the listener deletes
 * the program it inserted before reporting it, and logs the program id when
 * that delete fails too.
 *
 * It takes no ProgramSaveLock. Every program it writes is one it is creating,
 * and no other save can name a program before the import reports its id.
 *
 * @implements CanHandle<RecipeApplyRequested>
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 * @see \Siren\Programs\Service\Services\ProgramSetupService
 */
class CreateRecipePrograms implements CanHandle
{
    /**
     * Programs key their line-item filters on this type id, mirroring the
     * REST PUT path's {@see \Siren\Incentives\Core\Handlers\Interceptors\SaveLineItemFilters}.
     */
    protected const LINE_ITEM_FILTER_TYPE = 'program';

    /**
     * Lead-based incentive type ids that carry a `leadRequalificationDays`
     * window. Mirrors {@see \Siren\Essentials\Core\Incentives\Handlers\Interceptors\SetLeadIncentiveTypeMeta}'s
     * own list so the recipe path and the REST path agree on which programs
     * the setting applies to.
     */
    protected const LEAD_INCENTIVE_TYPES = ['leadFixed', 'leadFixedPerConversion', 'leadPercentageOfValue'];

    public function __construct(
        protected ProgramDatastore $programDatastore,
        protected ProgramSetupService $programSetupService,
        protected ProgramEngagementTypeDatastore $engagementTypeDatastore,
        protected ProgramPostConversionActionDatastore $postConversionActions,
        protected IncentiveConfigDatastore $incentiveConfigs,
        protected ConfigDatastore $configs,
        protected TransactionDetailLineItemTypesDatastore $lineItemTypesDatastore,
        protected TransactionDetailMustBeOwnerSettingDatastore $ownershipDatastore,
        protected ProgramTransactionDetailProductSkuDatastore $skuDatastore,
        protected TransactionDetailProductCategoryDatastore $categoryDatastore,
        protected LoggerStrategy $logger,
        protected UnitOfWork $unitOfWork,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        // Last and optional, so a construction that predates the sale rules still builds.
        protected ?SaleRuleSettings $saleRules = null,
    ) {
    }

    /**
     * Handle the RecipeApplyRequested event by creating programs.
     *
     * @param Event $event The RecipeApplyRequested event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('programs')) {
            return;
        }

        $payload = $event->getPayload();

        foreach ($payload->getPrograms() as $key => $programData) {
            // A trigger the recipe brings, one of its own events, becomes
            // the id that event got in this org.
            $programData = RecipePayload::withResolvedTriggers($programData, $event->triggerFor(...));

            try {
                // One program and everything written with it is one unit
                // of work. If a write fails part way, the whole record is
                // undone and reported as not created, so a recipe never
                // leaves half a program behind.
                $program = $this->unitOfWork->run(function () use ($key, $programData, $event) {
                    $incentiveType = Arr::get($programData, 'incentiveType', '');
                    $status = $this->statusFor($key, $programData, $event);

                    $builder = new ProgramBuilder();
                    $builder->setName(Arr::get($programData, 'name', ''))
                        ->setDescription(Arr::get($programData, 'description', ''))
                        ->setIncentiveType($incentiveType)
                        ->setIncentiveResolverType(Arr::get($programData, 'incentiveResolverType', ''))
                        ->setStatus($status)
                        ->setUnits(Arr::get($programData, 'units', 'currency'));

                    $program = $this->programDatastore->create($builder->build());
                    $programId = $program->getId();
                    $unfinishedId = $programId;

                    try {
                        if ($status === ProgramStatusTransitions::DRAFT) {
                            // The mark first, so a draft deleted after a later failure is never announced.
                            // When the mark fails, recordStatus() deletes the draft itself.
                            $unfinishedId = null;
                            $this->recordStatus($programId, $status);
                            $unfinishedId = $programId;
                        }

                        $transactionCompilers = Arr::get($programData, 'transactionCompilers', null);
                        $incentiveAmount = $this->extractIncentiveAmount($incentiveType, $programData);

                        if ($incentiveAmount !== null) {
                            $this->programSetupService->setupIncentiveConfig($program, $incentiveAmount);
                        }

                        if ($transactionCompilers !== null) {
                            $this->programSetupService->setupTransactionCompilers($program, $transactionCompilers);
                        }

                        $this->applyEngagementTypes($programId, $programData);

                        $this->applyPostConversionActions($programId, $programData);
                        $this->applyEngagementFilters($programId, $programData);
                        $this->applySaleRules($programId, $programData);
                        $this->applyLineItemFilters($programId, $programData);
                        $this->applyAutoApprove($programId, $programData);
                        $this->applyExpirationDays($programId, $programData);
                        $this->applyActiveConversionTypes($programId, $programData);
                        $this->applyLeadRequalificationDays($programId, $incentiveType, $programData);

                        // Last, so a live program is announced only once every setting is written.
                        if ($status !== ProgramStatusTransitions::DRAFT) {
                            $unfinishedId = null;
                            $this->recordStatus($programId, $status);
                        }
                    } catch (\Throwable $e) {
                        $this->abandon($unfinishedId, $status);

                        throw $e;
                    }

                    return $program;
                });

                // Report the record only once its unit of work has been saved.
                $event->addCreatedProgram($key, $program);
                $event->reportProgress('programs', 1);
            } catch (\Throwable $e) {
                if ($e instanceof SaleRulesNotSaved) {
                    $event->recordProgramResult((string) $key, 'failed', $e->getMessage());
                }

                // This program is not created, and the import goes on with the next one. Name it, so the log says which.
                $this->logger->logException(
                    LoggableThrowable::exception($e),
                    sprintf('Could not create recipe program %s, so the import goes on without it: %s', (string) $key, $e->getMessage()),
                    LoggableThrowable::context($e, ['recipeKey' => (string) $key])
                );
            }
        }
    }

    /**
     * The status this recipe program is created with. The one the recipe
     * names, unless it asks for a live program that isn't ready, which is
     * created as a draft and recorded on the event with what it still needs.
     * A status the rules don't allow throws, so the program isn't created.
     *
     * @param array<mixed> $programData
     * @throws \RuntimeException When the rules refuse the status.
     * @throws DatastoreErrorException When what the check reads can't be read.
     */
    protected function statusFor(string|int $key, array $programData, RecipeApplyRequested $event): string
    {
        $status = (string) ($programData['status'] ?? 'active');

        try {
            $this->guard->assertCanSave(null, $this->guardParams($programData, $status));
        } catch (ProgramNotReadyException $e) {
            $event->recordProgramResult((string) $key, 'drafted', null, $e->getMissing());

            return ProgramStatusTransitions::DRAFT;
        }

        return $status;
    }

    /**
     * The recipe program in the shape the guard reads, which is a create request's.
     *
     * @param array<mixed> $programData
     * @return array<string, mixed>
     */
    protected function guardParams(array $programData, string $status): array
    {
        $engagementTypes = [];

        foreach ((array) ($programData['engagementTypes'] ?? []) as $entry) {
            if (is_array($entry) && isset($entry['type']) && is_string($entry['type']) && $entry['type'] !== '') {
                $engagementTypes[$entry['type']] = ['calculationType' => is_string($entry['calculationType'] ?? null) ? $entry['calculationType'] : 'fixed'];
            }
        }

        return [
            'name' => $programData['name'] ?? '',
            'units' => $programData['units'] ?? 'currency',
            'status' => $status,
            'incentiveType' => $programData['incentiveType'] ?? '',
            'incentiveResolverType' => $programData['incentiveResolverType'] ?? '',
            'engagementTypes' => $engagementTypes,
            'incentiveTypeArgs' => is_array($programData['incentiveArgs'] ?? null) ? $programData['incentiveArgs'] : [],
        ];
    }

    /**
     * Undoes a program whose settings failed to write, where no transaction
     * will. A program inserted and not yet announced is deleted, and a live
     * one is marked as never live first, so its deletion sends no
     * `program.deleted`. Nothing happens on Siren Cloud, where the unit undoes
     * the insert.
     */
    protected function abandon(?int $unfinishedId, string $status): void
    {
        if ($unfinishedId === null || $this->unitOfWork->isActive()) {
            return;
        }

        if ($status !== ProgramStatusTransitions::DRAFT) {
            $this->statusWriter->markUnannounced($unfinishedId);
        }

        try {
            $this->programDatastore->delete($unfinishedId);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('Could not delete program %d after its settings failed to write. It stays behind.', $unfinishedId), ['programId' => $unfinishedId]);
        }
    }

    /**
     * Records the status of the program just inserted, in the same unit. Where
     * no transaction undoes the insert, deletes the program when that fails.
     *
     * @throws DatastoreErrorException
     */
    protected function recordStatus(int $programId, string $status): void
    {
        try {
            $this->statusWriter->created($programId, $status);
        } catch (DatastoreErrorException $e) {
            if (!$this->unitOfWork->isActive()) {
                try {
                    $this->programDatastore->delete($programId);
                } catch (DatastoreErrorException $deleteFailed) {
                    $this->logger->logException($deleteFailed, sprintf('Could not delete program %d after its status failed to record. It stays behind.', $programId), ['programId' => $programId]);
                }
            }

            throw $e;
        }
    }

    /**
     * Persists the post-conversion action strategies declared on the recipe program.
     *
     * Recipe action shape is `{type: string}` only. Concrete action strategies own any
     * additional configuration via their own properly-structured datastores; the recipe just
     * identifies which strategies are bound to the program.
     *
     * Delete-then-rewrite for idempotency, mirroring `ProgramSetupService::setupEngagementTypes`
     * and `setupTransactionCompilers`.
     *
     * @param array<mixed> $programData
     */
    protected function applyPostConversionActions(int $programId, array $programData): void
    {
        $actions = Arr::get($programData, 'postConversionActions');
        if (!is_array($actions)) {
            return;
        }

        try {
            $this->postConversionActions->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);

            foreach ($actions as $entry) {
                if (!is_array($entry) || !isset($entry['type']) || !is_string($entry['type']) || $entry['type'] === '') {
                    continue;
                }

                $this->postConversionActions->create([
                    'programId' => $programId,
                    'actionType' => $entry['type'],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persists the engagement (customer) filters a recipe program opts into. Stored as a JSON
     * id list under the generic `program` config type / `engagementFilters` key — the same
     * storage contract owned by the Plus interceptor
     * {@see \Siren\Plus\Core\Programs\Handlers\Interceptors\SaveProgramEngagementFilters}.
     *
     * Literals are used (not the Plus constants) so this core listener stays loadable on tiers
     * that strip `lib/Plus`. An id with no registered filter is harmless — no filter matches it.
     * Accepts both the flat string and `{type: string}` shapes for recipe round-trip parity.
     *
     * @param array<mixed> $programData
     */
    protected function applyEngagementFilters(int $programId, array $programData): void
    {
        $filters = Arr::get($programData, 'engagementFilters');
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
            $this->configs->setConfig('program', (string) $programId, 'engagementFilters', json_encode(array_keys($ids)));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Writes each sale rule the recipe program names, by the rule's id, as
     * the program routes do. A rule the recipe leaves out writes nothing,
     * so the program takes the rule's default. A rule that cannot be saved
     * stops the program, which is then reported as not created.
     *
     * @param array<mixed> $programData
     * @throws SaleRulesNotSaved
     */
    protected function applySaleRules(int $programId, array $programData): void
    {
        if ($this->saleRules === null) {
            return;
        }

        try {
            foreach ($this->saleRules->ruleIds() as $id) {
                $on = $programData[$id] ?? null;

                if (is_bool($on)) {
                    $this->saleRules->save(SaleRuleSettings::PROGRAM, $programId, $id, $on);
                }
            }
        } catch (DatastoreErrorException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
            /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new SaleRulesNotSaved($e);
        }
    }

    /**
     * Mirrors {@see \Siren\Distributions\Service\Listeners\CreateRecipeDistributors::applyLineItemFilters}.
     * Each filter axis is independent; absence/empty clears that axis so re-apply is idempotent.
     *
     * @param array<mixed> $programData
     */
    protected function applyLineItemFilters(int $programId, array $programData): void
    {
        $filters = Arr::get($programData, 'lineItemFilters');
        if (!is_array($filters)) {
            return;
        }

        $type = self::LINE_ITEM_FILTER_TYPE;

        try {
            $withTypes = $filters['withTypes'] ?? null;
            if (is_array($withTypes) && $withTypes !== []) {
                $this->lineItemTypesDatastore->setLineItemTypes(
                    $programId,
                    $type,
                    array_values(array_filter($withTypes, 'is_string')),
                );
            } else {
                $this->lineItemTypesDatastore->deleteLineItemTypes($programId, $type);
            }

            $collaboratorOwned = $filters['collaboratorOwned'] ?? null;
            if ($collaboratorOwned === true) {
                $this->ownershipDatastore->setRequiresOwnership($programId, $type, true);
            } else {
                $this->ownershipDatastore->deleteRequiresOwnership($programId, $type);
            }

            $withSkus = $filters['withSkus'] ?? null;
            if (is_array($withSkus) && $withSkus !== []) {
                $this->skuDatastore->setProductSkus(
                    $programId,
                    $type,
                    array_values(array_filter($withSkus, 'is_string')),
                );
            } else {
                $this->skuDatastore->deleteProductSkus($programId, $type);
            }

            $inCategories = $filters['inCategories'] ?? null;
            if (is_array($inCategories) && $inCategories !== []) {
                $this->categoryDatastore->setProductCategories(
                    $programId,
                    $type,
                    array_map('strval', array_values($inCategories)),
                );
            } else {
                $this->categoryDatastore->deleteProductCategories($programId, $type);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persist the recipe's autoApprove flag onto the program's incentive config.
     * Mirrors {@see \Siren\Incentives\Core\Handlers\Interceptors\SetAutoApproveConfig}'s
     * storage shape so the regular REST PUT and the recipe path agree.
     *
     * @param array<mixed> $programData
     */
    protected function applyAutoApprove(int $programId, array $programData): void
    {
        if (!array_key_exists('autoApprove', $programData)) {
            return;
        }

        $autoApprove = $programData['autoApprove'];
        if (!is_bool($autoApprove)) {
            return;
        }

        try {
            $this->incentiveConfigs->setConfig($programId, 'autoApprove', $autoApprove);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persist the engagement-expiration window. The recipe schema expresses
     * this in days; storage uses seconds via the `expirationTime` config key
     * (matching the regular REST path and {@see \Siren\Programs\Service\Listeners\RegisterExtendedProgramResolvers}'s
     * read-side conversion).
     *
     * @param array<mixed> $programData
     */
    protected function applyExpirationDays(int $programId, array $programData): void
    {
        $days = Arr::get($programData, 'expirationDays');
        if (!is_numeric($days)) {
            return;
        }

        $seconds = (int) $days * SaveExpirationTime::DAY_IN_SECONDS;

        try {
            $this->incentiveConfigs->setConfig($programId, 'expirationTime', (string) $seconds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Override the auto-derived activeConversionTypes when the recipe
     * declares the field explicitly. {@see \Siren\Programs\Service\Services\ProgramSetupService::setupIncentiveConfig}
     * always derives this from the incentive type (saleTransactionPercentage
     * → [sale, renewal], etc.) — without this override, a recipe that
     * narrowed it to ['sale'] only would round-trip back to the default.
     *
     * @param array<mixed> $programData
     */
    protected function applyActiveConversionTypes(int $programId, array $programData): void
    {
        $types = Arr::get($programData, 'activeConversionTypes');
        if (!is_array($types)) {
            return;
        }

        $types = array_values(array_filter($types, 'is_string'));
        if ($types === []) {
            return;
        }

        try {
            $this->incentiveConfigs->setConfig($programId, 'activeConversionTypes', json_encode($types));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Persist the lead requalification window for lead-based programs. Stored
     * as a plain integer day count under the `leadRequalificationDays` incentive
     * config key — the same shape the REST path's
     * {@see \Siren\Essentials\Core\Incentives\Handlers\Interceptors\SetLeadIncentiveTypeMeta}
     * writes and {@see \Siren\Programs\Service\Listeners\RegisterExtendedProgramResolvers}
     * reads back. Independent of the scalar payout amount, so it rides alongside
     * `payoutPerLead` in `incentiveArgs` rather than through `extractIncentiveAmount`.
     *
     * Gated on the lead incentive types so a non-lead recipe carrying a stray
     * value never persists a config the program won't read.
     *
     * @param array<mixed> $programData
     */
    protected function applyLeadRequalificationDays(int $programId, string $incentiveType, array $programData): void
    {
        if (!in_array($incentiveType, self::LEAD_INCENTIVE_TYPES, true)) {
            return;
        }

        $args = Arr::get($programData, 'incentiveArgs');
        if (!is_array($args) || !array_key_exists('leadRequalificationDays', $args)) {
            return;
        }

        $days = $args['leadRequalificationDays'];
        if (!is_numeric($days)) {
            return;
        }

        try {
            $this->incentiveConfigs->setConfig($programId, 'leadRequalificationDays', (int) $days);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Creates ProgramEngagementType rows from the recipe, supporting custom
     * calculationType and per-entry args. Falls back to 'fixed' calculation
     * with a 'value' arg when calculationType is omitted.
     *
     * @param array<mixed> $programData
     * @see \Siren\Programs\Service\Services\ProgramSetupService::setupEngagementTypes
     */
    protected function applyEngagementTypes(int $programId, array $programData): void
    {
        $engagementTypes = Arr::get($programData, 'engagementTypes', null);
        if (!is_array($engagementTypes) || $engagementTypes === []) {
            return;
        }

        try {
            $this->engagementTypeDatastore->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        foreach ($engagementTypes as $entry) {
            if (!is_array($entry) || !isset($entry['type']) || !is_string($entry['type']) || $entry['type'] === '') {
                continue;
            }

            $calculationType = isset($entry['calculationType']) && is_string($entry['calculationType'])
                ? $entry['calculationType']
                : 'fixed';

            try {
                /** @var \Siren\Programs\Core\Models\ProgramEngagementType $row */
                $row = $this->engagementTypeDatastore->create([
                    'programId' => $programId,
                    'engagementType' => $entry['type'],
                    'calculationType' => $calculationType,
                ]);

                $this->writeEngagementTypeArgs($row->getId(), $entry, $calculationType);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Writes calculation args for a ProgramEngagementType row. For 'fixed'
     * types, writes the 'value' arg. For other types (e.g. cascade), writes
     * all entries from the recipe's 'args' object.
     *
     * @param array<mixed> $entry
     */
    protected function writeEngagementTypeArgs(int $rowId, array $entry, string $calculationType): void
    {
        $subtype = (string) $rowId;

        if ($calculationType === 'fixed') {
            $value = isset($entry['value']) && is_numeric($entry['value'])
                ? (int) $entry['value']
                : 100;
            $this->configs->setConfig('programEngagementTypeArg', $subtype, 'value', (string) $value);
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
            $this->configs->setConfig('programEngagementTypeArg', $subtype, $argKey, (string) $argValue);
        }
    }

    /**
     * Extract the scalar incentive amount from the recipe's incentiveArgs
     * based on the incentiveType. Returns null when the args don't carry
     * the key the type expects.
     *
     * Mirrors ProgramSetupService::setupIncentiveConfig's key mapping.
     *
     * @param array<mixed> $programData
     */
    protected function extractIncentiveAmount(string $incentiveType, array $programData): ?int
    {
        $args = Arr::get($programData, 'incentiveArgs', null);
        if (!is_array($args)) {
            return null;
        }

        $key = match ($incentiveType) {
            'saleTransactionPercentage', 'leadPercentageOfValue' => 'transactionPercent',
            'saleFixedPerTransaction' => 'payoutPerTransaction',
            'saleFixedPerProduct' => 'payoutPerProduct',
            'leadFixedPerConversion' => 'payoutPerConversion',
            'leadFixed' => 'payoutPerLead',
            default => null,
        };

        if ($key === null || !array_key_exists($key, $args) || !is_numeric($args[$key])) {
            return null;
        }

        return (int) $args[$key];
    }
}
