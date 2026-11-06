<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Configs\Core\Models\CustomCurrency;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Fulfillments\Core\Models\Autofulfiller;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeApplyContext;
use Siren\Recipes\Core\Models\RecipePayload;

/**
 * Mutable event dispatched when a recipe should be applied.
 *
 * Carries a RecipePayload describing what to create, and accumulates the
 * created entities as handlers process the recipe. The cross-batch state
 * (which stanza this broadcast targets, offset/limit window, id-by-key
 * maps of entities created in prior batches) lives on the injected
 * {@see RecipeApplyContext} so the event stays focused on its accumulator
 * job.
 *
 * @see \Siren\Recipes\Core\Models\RecipePayload
 * @see \Siren\Recipes\Core\Models\RecipeApplyContext
 */
class RecipeApplyRequested implements Event
{
    protected RecipePayload $payload;
    protected RecipeApplyContext $context;

    /** @var array<string, Program> */
    protected array $createdPrograms = [];

    /** @var array<string, ProgramGroup> */
    protected array $createdProgramGroups = [];

    /** @var array<string, Distributor> */
    protected array $createdDistributors = [];

    /** @var array<string, array{id: int, name: string}> */
    protected array $createdCollaboratorGroups = [];

    /** @var array<string, Collaborator> */
    protected array $createdCollaborators = [];

    /** @var array<string, CustomCurrency> */
    protected array $createdCurrencies = [];

    /** @var array<string, Autofulfiller> */
    protected array $createdAutofulfillers = [];

    /**
     * What happened to each collaborator entry this batch handled, by
     * recipe key, in the order handled.
     *
     * @var \ArrayObject<string, array{key: string, email: string, outcome: string, reason: string|null, notes: list<string>, emailed: string|null}>
     */
    protected readonly \ArrayObject $collaboratorResults;

    /**
     * What happened to each product entry this batch handled, by recipe key.
     *
     * @var \ArrayObject<string, array{key: string, label: string, outcome: string, reason: string|null, notes: list<string>}>
     */
    protected readonly \ArrayObject $productResults;

    /**
     * Progress tallied by stanza type as listeners do work.
     *
     * @var array<string, int>
     */
    protected array $perStanzaProgress = [];

    /**
     * Optional subscriber called after each progress report so the task
     * handler can flush incrementally to the job row.
     *
     * @var (callable(string, int, array<string, int>): void)|null
     */
    protected $progressCallback = null;

    public function __construct(
        RecipePayload $payload,
        ?RecipeApplyContext $context = null,
    ) {
        $this->payload = $payload;
        $this->context = $context ?? new RecipeApplyContext();
        /** @var \ArrayObject<string, array{key: string, email: string, outcome: string, reason: string|null, notes: list<string>, emailed: string|null}> $results */
        $results = new \ArrayObject();
        $this->collaboratorResults = $results;
        /** @var \ArrayObject<string, array{key: string, label: string, outcome: string, reason: string|null, notes: list<string>}> $products */
        $products = new \ArrayObject();
        $this->productResults = $products;
    }

    public function getContext(): RecipeApplyContext
    {
        return $this->context;
    }

    public function isInBatch(string $stanza): bool
    {
        return $this->context->isInBatch($stanza);
    }

    public function getBatchOffset(): int
    {
        return $this->context->offset;
    }

    public function getBatchLimit(): int
    {
        return $this->context->limit;
    }

    /**
     * @template T
     * @param array<array-key, T> $items
     * @return array<array-key, T>
     */
    public function sliceForBatch(string $stanza, array $items): array
    {
        return $this->context->sliceForBatch($stanza, $items);
    }

    public function getProgramIdForKey(string $key): ?int
    {
        if (isset($this->createdPrograms[$key])) {
            return $this->createdPrograms[$key]->getId();
        }
        return $this->context->programIdsByKey[$key] ?? null;
    }

    public function getProgramGroupIdForKey(string $key): ?int
    {
        if (isset($this->createdProgramGroups[$key])) {
            return $this->createdProgramGroups[$key]->getId();
        }
        return $this->context->programGroupIdsByKey[$key] ?? null;
    }

    public function getDistributorIdForKey(string $key): ?int
    {
        if (isset($this->createdDistributors[$key])) {
            return $this->createdDistributors[$key]->getId();
        }
        return $this->context->distributorIdsByKey[$key] ?? null;
    }

    public function getCollaboratorGroupIdForKey(string $key): ?int
    {
        return $this->createdCollaboratorGroups[$key]['id']
            ?? $this->context->collaboratorGroupIdsByKey[$key]
            ?? null;
    }

    public function getCollaboratorIdForKey(string $key): ?int
    {
        if (isset($this->createdCollaborators[$key])) {
            return $this->createdCollaborators[$key]->getId();
        }
        return $this->context->collaboratorIdsByKey[$key] ?? null;
    }

    public function getPayload(): RecipePayload
    {
        return $this->payload;
    }

    public function addCreatedProgram(string $key, Program $program): void
    {
        $this->createdPrograms[$key] = $program;
    }

    public function addCreatedProgramGroup(string $key, ProgramGroup $group): void
    {
        $this->createdProgramGroups[$key] = $group;
    }

    public function addCreatedDistributor(string $key, Distributor $distributor): void
    {
        $this->createdDistributors[$key] = $distributor;
    }

    /**
     * Records a collaborator group created during this batch. Uses primitive
     * types to avoid a Plus-tier import on this Core-tier event.
     *
     * @param string $key Recipe-local group key.
     * @param int $id The created group's database ID.
     * @param string $name The group name (carried for result summaries).
     */
    public function addCreatedCollaboratorGroup(string $key, int $id, string $name): void
    {
        $this->createdCollaboratorGroups[$key] = ['id' => $id, 'name' => $name];
    }

    public function addCreatedCollaborator(string $key, Collaborator $collaborator): void
    {
        $this->createdCollaborators[$key] = $collaborator;
    }

    /**
     * Records what happened to one collaborator entry, so the import's
     * result can say who was added, updated, skipped or failed and why.
     *
     * @param string $outcome One of added, updated, skipped or failed.
     * @param string|null $reason Why it was skipped or failed.
     * @param list<string> $notes Smaller problems on an entry that was still imported.
     * @param string|null $emailed What became of its email: queued, alreadyInvited, hasAccount or unavailable.
     */
    public function recordCollaboratorResult(string $key, string $email, string $outcome, ?string $reason = null, array $notes = [], ?string $emailed = null): void
    {
        $this->collaboratorResults->offsetSet($key, [
            'key' => $key,
            'email' => $email,
            'outcome' => $outcome,
            'reason' => $reason,
            'notes' => $notes,
            'emailed' => $emailed,
        ]);
    }

    /**
     * @return list<array{key: string, email: string, outcome: string, reason: string|null, notes: list<string>, emailed: string|null}>
     */
    public function getCollaboratorResults(): array
    {
        return array_values($this->collaboratorResults->getArrayCopy());
    }

    /**
     * Records what happened to one product entry, so the import's result
     * can say which products were added, updated, skipped or failed and why.
     *
     * @param string $label What the merchant knows the entry by, such as its SKU.
     * @param string $outcome One of added, updated, skipped or failed.
     * @param list<string> $notes Smaller problems on an entry that was still applied.
     */
    public function recordProductResult(string $key, string $label, string $outcome, ?string $reason = null, array $notes = []): void
    {
        $this->productResults->offsetSet($key, [
            'key' => $key,
            'label' => $label,
            'outcome' => $outcome,
            'reason' => $reason,
            'notes' => $notes,
        ]);
    }

    /**
     * @return list<array{key: string, label: string, outcome: string, reason: string|null, notes: list<string>}>
     */
    public function getProductResults(): array
    {
        return array_values($this->productResults->getArrayCopy());
    }

    /**
     * @return array<string, Program>
     */
    public function getCreatedPrograms(): array
    {
        return $this->createdPrograms;
    }

    /**
     * @return array<string, ProgramGroup>
     */
    public function getCreatedProgramGroups(): array
    {
        return $this->createdProgramGroups;
    }

    /**
     * @return array<string, Distributor>
     */
    public function getCreatedDistributors(): array
    {
        return $this->createdDistributors;
    }

    /**
     * Records a custom currency created by a handler.
     *
     * @param string $key The recipe-defined currency key.
     * @param CustomCurrency $currency The created currency model.
     * @return void
     */
    public function addCreatedCurrency(string $key, CustomCurrency $currency): void
    {
        $this->createdCurrencies[$key] = $currency;
    }

    /**
     * Records an autofulfiller created by a handler.
     *
     * @param string $key The recipe-defined autofulfiller key.
     * @param Autofulfiller $autofulfiller The created autofulfiller model.
     * @return void
     */
    public function addCreatedAutofulfiller(string $key, Autofulfiller $autofulfiller): void
    {
        $this->createdAutofulfillers[$key] = $autofulfiller;
    }

    /**
     * @return array<string, CustomCurrency>
     */
    public function getCreatedCurrencies(): array
    {
        return $this->createdCurrencies;
    }

    /**
     * @return array<string, Autofulfiller>
     */
    public function getCreatedAutofulfillers(): array
    {
        return $this->createdAutofulfillers;
    }

    /**
     * @return array<string, array{id: int, name: string}>
     */
    public function getCreatedCollaboratorGroups(): array
    {
        return $this->createdCollaboratorGroups;
    }

    /**
     * @return array<string, Collaborator>
     */
    public function getCreatedCollaborators(): array
    {
        return $this->createdCollaborators;
    }

    public static function getId(): string
    {
        return 'recipe_apply_requested';
    }

    /**
     * @param callable(string $stanza, int $n, array<string, int> $totals): void $callback
     */
    public function onProgress(callable $callback): void
    {
        $this->progressCallback = $callback;
    }

    /**
     * Report that $n items of the given stanza were processed. Listeners
     * call this after each successful create so the frontend's per-stanza
     * progress bars can animate as work proceeds. When running inside
     * {@see \Siren\Recipes\Service\Executors\RecipeImportJobExecutor}, the
     * registered callback updates the JobContext, which throttles DB writes.
     */
    public function reportProgress(string $stanza, int $n = 1): void
    {
        if ($n <= 0) {
            return;
        }
        $this->perStanzaProgress[$stanza] = ($this->perStanzaProgress[$stanza] ?? 0) + $n;
        if ($this->progressCallback !== null) {
            ($this->progressCallback)($stanza, $n, $this->perStanzaProgress);
        }
    }

    /**
     * @return array<string, int>
     */
    public function getPerStanzaProgress(): array
    {
        return $this->perStanzaProgress;
    }
}
