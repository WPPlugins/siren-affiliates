<?php

namespace Siren\Recipes\Service\Executors;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Interfaces\RecipeImportBatchLimitProvider;
use Siren\Recipes\Core\Models\RecipeApplyContext;
use Siren\Recipes\Core\Models\RecipeImportOptions;
use Siren\Recipes\Core\Models\RecipePayload;
use Siren\Recipes\Core\Models\RecipeVariableAnswers;
use Siren\Recipes\Service\Adapters\RecipePayloadAdapter;
use Siren\Recipes\Service\Adapters\RecipeResultAdapter;
use Siren\Recipes\Service\Exceptions\RecipeVariableAnswersRefused;
use Siren\Recipes\Service\Listeners\SkipRecipeEnrollers;
use Siren\Recipes\Service\Services\RecipeVariableAnswerResolver;

/**
 * Drives a recipe import across multiple JobTask invocations using the
 * generic Jobs framework. Replaces the bespoke {@see \Siren\Recipes\Core\Tasks\RecipeImportTask}
 * runner — the phase state now lives in {@see Job::getPayload()} and
 * re-enqueueing happens via {@see JobContext::continueAs()}; the
 * framework handles the task dispatch.
 *
 * Phases:
 *  - setup: creates programs, groups, distributors, tracking, commerce;
 *    seeds the first batch of collaborators.
 *  - collaborators: processes one page of collaborators; re-continues
 *    until drained.
 *  - products: processes one page of products, after the collaborators
 *    their owners may name; re-continues until drained.
 *  - mappings: processes one page of mappings; re-continues until
 *    drained.
 *  - finalize: makes the recipe's condition sets, then its enrollers, each
 *    in a batch of their own, once every record they can name exists; then
 *    notifies Beacon and returns normally so the framework marks the job
 *    complete.
 *
 * Payload shape:
 * ```
 * {
 *   recipe: { ...full recipe JSON... },
 *   phase: 'setup' | 'collaborators' | 'mappings' | 'finalize',
 *   offset: int (within stanza),
 *   totals: { programs: N, collaborators: N, ... }  // per-stanza totals
 * }
 * ```
 *
 * The recipe JSON rides along on every continuation because listeners
 * need the full payload to resolve cross-stanza references. Write
 * amplification is bounded by the continuation count, which is
 * proportional to collaborator/mapping batch count — not collaborator
 * count.
 */
class RecipeImportJobExecutor implements JobExecutor
{
    public const TYPE = 'recipe_import';

    public const PHASE_SETUP = 'setup';
    public const PHASE_COLLABORATORS = 'collaborators';
    public const PHASE_COLLABORATOR_GROUP_MEMBERS = 'collaboratorGroupMembers';
    public const PHASE_PRODUCTS = 'products';
    public const PHASE_MAPPINGS = 'mappings';
    public const PHASE_FINALIZE = 'finalize';

    /** Where the job's result keeps the id of the member who applied the recipe. */
    public const ACTOR_RESULT_KEY = 'actorId';

    /**
     * Where a failed job's result says why setup refused it, read by
     * {@see \Siren\Recipes\Service\Projections\RecipeImportJobProjection::toDetail()}.
     */
    public const FAILURE_KIND_RESULT_KEY = 'failureKind';

    /** The failure kind of an import whose variable answers setup refused. */
    public const FAILURE_KIND_VARIABLE_ANSWERS = 'variableAnswers';

    /**
     * Where the job's result keeps the existing records the import was
     * linked to, for the result screen's "Linked to" list
     * ({@see RecipeVariableAnswerResolver::linkedRecords()}).
     */
    public const LINKED_RECORDS_RESULT_KEY = 'linkedRecords';

    public function __construct(
        private readonly EventStrategy $events,
        private readonly RecipePayloadAdapter $payloadAdapter,
        private readonly RecipeResultAdapter $resultAdapter,
        private readonly RecipeImportBatchLimitProvider $batchLimits,
        private readonly RecipeVariableAnswerResolver $variableAnswers
    ) {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return \Siren\Recipes\Core\Models\RecipeAccess::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        $payload = $job->getPayload();
        $recipe = is_array($payload['recipe'] ?? null) ? $payload['recipe'] : [];
        $phase = is_string($payload['phase'] ?? null) ? $payload['phase'] : self::PHASE_SETUP;
        $offset = isset($payload['offset']) ? max(0, (int) $payload['offset']) : 0;
        /** @var array<string, int> $totals */
        $totals = is_array($payload['totals'] ?? null) ? $payload['totals'] : [];

        $recipePayload = $this->payloadAdapter->fromArray($recipe);

        switch ($phase) {
            case self::PHASE_SETUP:
                $options = is_array($payload['options'] ?? null) ? $payload['options'] : [];
                $answers = RecipeImportOptions::variableAnswersFrom($options[RecipeImportOptions::VARIABLE_ANSWERS_PARAM] ?? null);
                $this->runSetup($job, $context, $recipePayload, $recipe, $totals, $answers);
                return;
            case self::PHASE_COLLABORATORS:
                $this->runCollaborators($job, $context, $recipePayload, $recipe, $totals, $offset);
                return;
            case self::PHASE_COLLABORATOR_GROUP_MEMBERS:
                $this->runCollaboratorGroupMembers($job, $context, $recipePayload, $recipe, $totals);
                return;
            case self::PHASE_PRODUCTS:
                $this->runProducts($job, $context, $recipePayload, $recipe, $totals, $offset);
                return;
            case self::PHASE_MAPPINGS:
                $this->runMappings($job, $context, $recipePayload, $recipe, $totals, $offset);
                return;
            case self::PHASE_FINALIZE:
                $this->runFinalize($job, $context, $recipePayload);
                return;
        }
    }

    /**
     * First pass: create programs, groups, distributors, tracking +
     * commerce settings, plus the first collaborator batch. Small
     * recipes complete entirely within this phase.
     *
     * Before anything is created, the answers to the recipe's variables are
     * checked again, since a record may have gone since the request was
     * checked and some callers enqueue the job without that check. A
     * refusal fails the job with nothing created and marks the result's
     * failure kind. The records the answers name are written to the result
     * once, for the result screen. The answers reach every batch this phase
     * runs. Only a
     * distributor's program limit may name a variable, and distributors are
     * created whole here, so later phases need none.
     *
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     * @param array<string, int> $answers Record id by variable identifier, from the job's options.
     */
    private function runSetup(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals,
        array $answers
    ): void {
        try {
            $variableAnswers = $this->variableAnswers->resolve($recipe, $answers);
        } catch (RecipeVariableAnswersRefused $refused) {
            $context->mergeResult([self::FAILURE_KIND_RESULT_KEY => self::FAILURE_KIND_VARIABLE_ANSWERS]);

            throw $refused;
        }

        $linked = $this->variableAnswers->linkedRecords($recipe, $variableAnswers);
        if ($linked !== []) {
            $context->mergeResult([self::LINKED_RECORDS_RESULT_KEY => $linked]);
        }

        $processed = $this->perStanzaProcessed($job);

        foreach (['currencies', 'autofulfillers', 'customEvents', 'programs', 'programGroups', 'distributors', 'collaboratorGroups', 'tracking', 'commerce', 'notifications'] as $stanza) {
            $this->runBatch($job, $context, $recipePayload, $stanza, 0, PHP_INT_MAX, $processed, $totals, $variableAnswers);
        }

        $collaboratorTotal = count($recipePayload->getCollaborators());
        if ($collaboratorTotal > 0) {
            $this->runBatch(
                $job,
                $context,
                $recipePayload,
                'collaborators',
                0,
                $this->collaboratorBatchLimit(),
                $processed,
                $totals,
                $variableAnswers
            );
        }

        $nextCollaboratorOffset = $processed['collaborators'] ?? 0;
        if ($nextCollaboratorOffset < $collaboratorTotal) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_COLLABORATORS,
                'offset' => $nextCollaboratorOffset,
                'totals' => $totals,
            ]);
            return;
        }

        $this->advancePastCollaborators($context, $recipePayload, $recipe, $totals);
    }

    /**
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function runCollaborators(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals,
        int $offset
    ): void {
        $processed = $this->perStanzaProcessed($job);

        $this->runBatch(
            $job,
            $context,
            $recipePayload,
            'collaborators',
            $offset,
            $this->collaboratorBatchLimit(),
            $processed,
            $totals
        );

        $nextOffset = $processed['collaborators'] ?? $offset;
        if ($nextOffset < count($recipePayload->getCollaborators())) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_COLLABORATORS,
                'offset' => $nextOffset,
                'totals' => $totals,
            ]);
            return;
        }

        $this->advancePastCollaborators($context, $recipePayload, $recipe, $totals);
    }

    /**
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function runMappings(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals,
        int $offset
    ): void {
        $processed = $this->perStanzaProcessed($job);

        $this->runBatch(
            $job,
            $context,
            $recipePayload,
            'mappings',
            $offset,
            $this->mappingBatchLimit(),
            $processed,
            $totals
        );

        $nextOffset = $processed['mappings'] ?? $offset;
        if ($nextOffset < count($recipePayload->getMappings())) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_MAPPINGS,
                'offset' => $nextOffset,
                'totals' => $totals,
            ]);
            return;
        }

        $context->continueAs([
            'recipe' => $recipe,
            'phase' => self::PHASE_FINALIZE,
            'offset' => 0,
            'totals' => $totals,
        ]);
    }

    private function runFinalize(Job $job, JobContext $context, RecipePayload $recipePayload): void
    {
        // Enrollers come last, after every program, distributor, group and
        // collaborator the recipe makes, so each place they name exists and
        // nothing the import does to its own collaborators can start one.
        // The condition sets they start from come just before them, once
        // every record a set's conditions name exists.
        $processed = $this->perStanzaProcessed($job);
        /** @var array<string, int> $totals */
        $totals = is_array($job->getPayload()['totals'] ?? null) ? $job->getPayload()['totals'] : [];

        if ($recipePayload->getConditionSets() !== []) {
            $this->runBatch($job, $context, $recipePayload, 'conditionSets', 0, PHP_INT_MAX, $processed, $totals);
        }

        if ($recipePayload->getEnrollers() !== []) {
            $this->runBatch($job, $context, $recipePayload, 'enrollers', 0, PHP_INT_MAX, $processed, $totals);
        }

        $event = $this->newEvent($recipePayload, $context, 'finalize', jobId: $job->getJobId());
        $this->events->broadcast($event);
        $this->mergeProgramResults($context, $event);
        // Return normally — framework marks complete after finalFlush.
    }

    /**
     * Populate collaborator group members now that all collaborators exist.
     * Runs as a single unbatched pass since group member counts are small
     * relative to collaborator counts.
     *
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function runCollaboratorGroupMembers(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals
    ): void {
        $processed = $this->perStanzaProcessed($job);
        $this->runBatch($job, $context, $recipePayload, 'collaboratorGroupMembers', 0, PHP_INT_MAX, $processed, $totals);

        $this->advancePastCollaboratorGroupMembers($context, $recipePayload, $recipe, $totals);
    }

    /**
     * Decide whether to jump to collaboratorGroupMembers, mappings,
     * or straight to finalize once the collaborators stanza is drained.
     *
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function advancePastCollaborators(
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals
    ): void {
        if (count($recipePayload->getCollaboratorGroups()) > 0) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_COLLABORATOR_GROUP_MEMBERS,
                'offset' => 0,
                'totals' => $totals,
            ]);
            return;
        }

        $this->advancePastCollaboratorGroupMembers($context, $recipePayload, $recipe, $totals);
    }

    /**
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function advancePastCollaboratorGroupMembers(
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals
    ): void {
        if (count($recipePayload->getProducts()) > 0) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_PRODUCTS,
                'offset' => 0,
                'totals' => $totals,
            ]);
            return;
        }

        $this->advancePastProducts($context, $recipePayload, $recipe, $totals);
    }

    /**
     * Products are applied in pages, like collaborators, since an import
     * of a store's catalog can hold thousands.
     *
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function runProducts(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals,
        int $offset
    ): void {
        $processed = $this->perStanzaProcessed($job);

        $this->runBatch($job, $context, $recipePayload, 'products', $offset, $this->collaboratorBatchLimit(), $processed, $totals);

        $nextOffset = $processed['products'] ?? $offset;
        if ($nextOffset < count($recipePayload->getProducts())) {
            $context->continueAs([
                'recipe' => $recipe,
                'phase' => self::PHASE_PRODUCTS,
                'offset' => $nextOffset,
                'totals' => $totals,
            ]);
            return;
        }

        $this->advancePastProducts($context, $recipePayload, $recipe, $totals);
    }

    /**
     * @param array<mixed> $recipe
     * @param array<string, int> $totals
     */
    private function advancePastProducts(
        JobContext $context,
        RecipePayload $recipePayload,
        array $recipe,
        array $totals
    ): void {
        $phase = count($recipePayload->getMappings()) > 0 ? self::PHASE_MAPPINGS : self::PHASE_FINALIZE;
        $context->continueAs([
            'recipe' => $recipe,
            'phase' => $phase,
            'offset' => 0,
            'totals' => $totals,
        ]);
    }

    /**
     * Broadcast one scoped event, accumulate progress into
     * $processed, merge batch-created entities into Job::result via
     * $context->mergeResult(), and flush the running progress snapshot.
     *
     * @param array<string, int> $processed
     * @param array<string, int> $totals
     */
    private function runBatch(
        Job $job,
        JobContext $context,
        RecipePayload $recipePayload,
        string $stanza,
        int $offset,
        int $limit,
        array &$processed,
        array $totals,
        ?RecipeVariableAnswers $variableAnswers = null
    ): void {
        $event = $this->newEvent($recipePayload, $context, $stanza, $offset, $limit, $variableAnswers, $job->getJobId());

        $failed = $this->failedCount($context);
        $event->onProgress(function (string $_stanza, int $n, array $_totals) use (&$processed, $totals, $context, $failed): void {
            $processedCopy = $processed;
            $processedCopy[$_stanza] = ($processedCopy[$_stanza] ?? 0) + $n;
            $context->updateProgress($this->progressSnapshot($totals, $processedCopy, $failed));
        });

        $this->events->broadcast($event);

        if ($stanza === 'conditionSets') {
            $this->skipUnansweredConditionSets($event);
        }

        if ($stanza === 'enrollers') {
            $this->skipUnansweredEnrollers($event);
        }

        // Roll this batch's per-stanza progress into the cumulative map.
        foreach ($event->getPerStanzaProgress() as $st => $count) {
            $processed[$st] = ($processed[$st] ?? 0) + $count;
        }

        // Persist the accumulated createdEntities onto Job::result so
        // the next continuation can reseed cross-batch id maps.
        $existing = $this->createdEntities($context);
        $batchCreated = $this->resultAdapter->toApplyResponse([
            'programs' => $event->getCreatedPrograms(),
            'programGroups' => $event->getCreatedProgramGroups(),
            'distributors' => $event->getCreatedDistributors(),
            'collaboratorGroups' => $event->getCreatedCollaboratorGroups(),
            'collaborators' => $event->getCreatedCollaborators(),
            'currencies' => $event->getCreatedCurrencies(),
            'autofulfillers' => $event->getCreatedAutofulfillers(),
        ]);
        $merged = [
            'programs' => array_merge($existing['programs'] ?? [], $batchCreated['programs']),
            'programGroups' => array_merge($existing['programGroups'] ?? [], $batchCreated['programGroups']),
            'distributors' => array_merge($existing['distributors'] ?? [], $batchCreated['distributors']),
            'collaboratorGroups' => array_merge($existing['collaboratorGroups'] ?? [], $batchCreated['collaboratorGroups']),
            'collaborators' => array_merge($existing['collaborators'] ?? [], $batchCreated['collaborators']),
            'currencies' => array_merge($existing['currencies'] ?? [], $batchCreated['currencies']),
            'autofulfillers' => array_merge($existing['autofulfillers'] ?? [], $batchCreated['autofulfillers']),
        ];
        $context->mergeResult(['createdEntities' => $merged]);

        // What happened to each collaborator, product and enroller, by
        // recipe key, so the result can say what was added, updated,
        // skipped or failed.
        // A batch run again after a crash writes its entries over the first
        // run's.
        foreach (['collaboratorResults' => $event->getCollaboratorResults(), 'productResults' => $event->getProductResults(), 'conditionSetResults' => $event->getConditionSetResults(), 'enrollerResults' => $event->getEnrollerResults()] as $name => $batchResults) {
            if ($batchResults === []) {
                continue;
            }

            $results = $this->results($context, $name);
            foreach ($batchResults as $result) {
                $results[$result['key']] = $result;
            }
            $context->mergeResult([$name => $results]);
        }

        $this->mergeProgramResults($context, $event);

        // End-of-batch flush: push the latest cumulative counters
        // through so the polling UI reflects progress even if the
        // listener's onProgress callbacks didn't cross FLUSH_THRESHOLD.
        $context->updateProgress($this->progressSnapshot($totals, $processed, $this->failedCount($context)));
    }

    /**
     * Records each enroller entry the batch left with no result as skipped
     * for the edition, and counts it as handled. Exactly one listener answers
     * for enrollers on a build that is put together as shipped. A
     * development install of a lower edition can hold the enrollers listener's
     * file with its initializer never loaded, so neither answers there, and
     * nothing should be dropped without a word or leave progress short of
     * its total.
     */
    private function skipUnansweredEnrollers(RecipeApplyRequested $event): void
    {
        $answered = array_column($event->getEnrollerResults(), 'key');

        foreach ($event->getPayload()->getEnrollers() as $key => $entry) {
            $key = (string) $key;

            if (in_array($key, $answered, true)) {
                continue;
            }

            $name = is_string($entry['name'] ?? null) && $entry['name'] !== '' ? $entry['name'] : $key;
            $event->recordEnrollerResult($key, $name, 'skipped', SkipRecipeEnrollers::reason($name));
            $event->reportProgress('enrollers', 1);
        }
    }

    /**
     * Records each condition set entry the batch left with no result as
     * skipped for the edition, as {@see skipUnansweredEnrollers()} does for
     * enrollers, and for the same reason: a development install of a lower
     * edition can hold the listener's file with its initializer never loaded.
     */
    private function skipUnansweredConditionSets(RecipeApplyRequested $event): void
    {
        $answered = array_column($event->getConditionSetResults(), 'key');

        foreach ($event->getPayload()->getConditionSets() as $key => $entry) {
            $key = (string) $key;

            if (in_array($key, $answered, true)) {
                continue;
            }

            $name = is_string($entry['name'] ?? null) && $entry['name'] !== '' ? $entry['name'] : $key;
            $event->recordConditionSetResult($key, $name, 'skipped', SkipRecipeEnrollers::conditionSetReason($name));
            $event->reportProgress('conditionSets', 1);
        }
    }

    /**
     * Keeps what happened to each recipe program that did not arrive as
     * written, by recipe key, on the job's result, as collaborator and
     * product results are. A program a later batch took live loses the
     * `drafted` result an earlier batch stored for it.
     */
    private function mergeProgramResults(JobContext $context, RecipeApplyRequested $event): void
    {
        $cleared = $event->getClearedProgramKeys();
        $recorded = $event->getProgramResults();

        if ($cleared === [] && $recorded === []) {
            return;
        }

        $results = $this->results($context, 'programResults');

        foreach ($cleared as $key) {
            unset($results[$key]);
        }

        foreach ($recorded as $result) {
            $results[$result['key']] = $result;
        }

        $context->mergeResult(['programResults' => $results]);
    }

    /**
     * Build the unified progress map the framework writes to the job row.
     * Headline counters (`total`, `processed`, `failed`) are what the
     * list screen reads; the `perStanza*` maps are the per-type detail
     * the progress UI renders per-stanza.
     *
     * @param array<string, int> $totals
     * @param array<string, int> $processed
     * @return array<string, mixed>
     */
    private function progressSnapshot(array $totals, array $processed, int $failed = 0): array
    {
        return [
            JobContext::KEY_TOTAL => (int) array_sum($totals),
            JobContext::KEY_PROCESSED => (int) array_sum($processed),
            JobContext::KEY_FAILED => $failed,
            'perStanzaTotals' => $totals,
            'perStanzaProcessed' => $processed,
        ];
    }

    /**
     * Build a fresh RecipeApplyRequested event scoped to this batch and
     * seeded with id-by-key maps pulled from the in-memory result
     * accumulated on JobContext. RecipeApplyContext carries these so
     * cross-batch bindings (e.g. Collaborators → programs) resolve even
     * though full Model objects aren't carried between PHP processes.
     * Setup batches also carry the resolved variable answers.
     */
    private function newEvent(
        RecipePayload $recipePayload,
        JobContext $jobContext,
        ?string $batchStanza = null,
        int $batchOffset = 0,
        int $batchLimit = PHP_INT_MAX,
        ?RecipeVariableAnswers $variableAnswers = null,
        ?string $jobId = null
    ): RecipeApplyRequested {
        $created = $this->createdEntities($jobContext);
        $applyContext = new RecipeApplyContext(
            $batchStanza,
            $batchOffset,
            $batchLimit,
            $this->flattenIdMap($created['programs'] ?? []),
            $this->flattenIdMap($created['programGroups'] ?? []),
            $this->flattenIdMap($created['distributors'] ?? []),
            $this->flattenIdMap($created['collaboratorGroups'] ?? []),
            $this->flattenIdMap($created['collaborators'] ?? []),
            $this->actorOf($jobContext),
            $variableAnswers,
            $this->conditionSetIds($jobContext),
            $this->conditionSetResultsByKey($jobContext),
            $jobId,
        );
        return new RecipeApplyRequested($recipePayload, $applyContext);
    }

    /**
     * The member who applied the recipe. {@see \Siren\Recipes\Service\Rest\ApplyRecipe}
     * keeps their id on the job's result, which every phase keeps.
     */
    private function actorOf(JobContext $jobContext): ?int
    {
        $id = $jobContext->getResult()[self::ACTOR_RESULT_KEY] ?? null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /**
     * The set each of the recipe's condition sets became, by recipe key, from
     * the results an earlier batch of this import stored: one made or kept.
     * A set that wasn't set up has no id.
     *
     * @return array<string, int>
     */
    private function conditionSetIds(JobContext $jobContext): array
    {
        $ids = [];

        foreach ($this->results($jobContext, 'conditionSetResults') as $key => $result) {
            $setId = $result['setId'] ?? null;

            if (is_int($setId) && $setId > 0) {
                $ids[(string) $key] = $setId;
            }
        }

        return $ids;
    }

    /**
     * What earlier batches of this import recorded for each of the recipe's
     * condition sets, by recipe key.
     *
     * @return array<string, array{key: string, name: string, outcome: string, reason: string|null, setId: int|null}>
     */
    private function conditionSetResultsByKey(JobContext $jobContext): array
    {
        $rows = [];

        foreach ($this->results($jobContext, 'conditionSetResults') as $key => $result) {
            $setId = $result['setId'] ?? null;
            $reason = $result['reason'] ?? null;
            $rows[(string) $key] = [
                'key' => (string) $key,
                'name' => is_string($result['name'] ?? null) ? $result['name'] : (string) $key,
                'outcome' => is_string($result['outcome'] ?? null) ? $result['outcome'] : 'skipped',
                'reason' => is_string($reason) ? $reason : null,
                'setId' => is_int($setId) ? $setId : null,
            ];
        }

        return $rows;
    }

    /**
     * @param list<array{key: string, id: int, name: string}> $entities
     * @return array<string, int>
     */
    private function flattenIdMap(array $entities): array
    {
        $map = [];
        foreach ($entities as $entity) {
            $map[$entity['key']] = $entity['id'];
        }
        return $map;
    }

    /** @return array<string, int> */
    private function perStanzaProcessed(Job $job): array
    {
        $progress = $job->getProgress();
        /** @var array<string, int> $processed */
        $processed = is_array($progress['perStanzaProcessed'] ?? null) ? $progress['perStanzaProcessed'] : [];
        return $processed;
    }

    /** @return array<string, list<array{key: string, id: int, name: string}>> */
    private function createdEntities(JobContext $context): array
    {
        /** @var array<string, list<array{key: string, id: int, name: string}>> $map */
        $map = $context->getResult()['createdEntities'] ?? [];
        return $map;
    }

    /**
     * The results so far under the given name, by recipe key.
     *
     * @return array<string, array<string, mixed>>
     */
    private function results(JobContext $context, string $name): array
    {
        /** @var array<string, array<string, mixed>> $results */
        $results = $context->getResult()[$name] ?? [];

        return $results;
    }

    /**
     * How many collaborator, product, condition set and enroller entries
     * failed so far.
     */
    private function failedCount(JobContext $context): int
    {
        $failed = 0;

        foreach (['collaboratorResults', 'productResults', 'conditionSetResults', 'enrollerResults'] as $name) {
            $failed += count(array_filter($this->results($context, $name), static fn (array $result): bool => ($result['outcome'] ?? null) === 'failed'));
        }

        return $failed;
    }

    private function collaboratorBatchLimit(): int
    {
        return $this->batchLimits->collaboratorBatchLimit();
    }

    private function mappingBatchLimit(): int
    {
        return $this->batchLimits->mappingBatchLimit();
    }
}
