<?php

namespace Siren\Recipes\Core\Models;

/**
 * Immutable value object carrying the cross-batch state a recipe-apply
 * broadcast needs: which stanza this batch targets, the offset/limit window
 * into that stanza, and the id-by-key maps of entities created in prior
 * batches so listeners can resolve cross-batch references.
 *
 * Keeps {@see \Siren\Recipes\Core\Events\RecipeApplyRequested} focused on
 * its accumulator job. The event still carries a payload and collects newly
 * created entities; the pagination and rehydration state lives here.
 *
 * A null `$stanza` means "run every listener in full" (the SaaS synchronous
 * TaskStrategy path and small imports). A non-null stanza limits the
 * broadcast to a single listener processing one page of items.
 */
final class RecipeApplyContext
{
    public readonly ?string $stanza;
    public readonly int $offset;
    public readonly int $limit;

    /** @var array<string, int> */
    public readonly array $programIdsByKey;

    /** @var array<string, int> */
    public readonly array $programGroupIdsByKey;

    /** @var array<string, int> */
    public readonly array $distributorIdsByKey;

    /** @var array<string, int> */
    public readonly array $collaboratorGroupIdsByKey;

    /** @var array<string, int> */
    public readonly array $collaboratorIdsByKey;

    /**
     * The member who applied the recipe, or null when no member did, such as
     * a generator scenario. Only the id travels, and the notes link it.
     */
    public readonly ?int $actorId;

    /**
     * The existing record each of the recipe's variables ties to, as the
     * person answered. Read by RecipeApplyRequested's id lookups after the
     * maps of created records, and never counted as created.
     */
    public readonly RecipeVariableAnswers $variableAnswers;

    /**
     * The condition set each of the recipe's sets became, by recipe key: the
     * set an earlier batch of this import made or kept. A set that wasn't
     * set up has no entry.
     *
     * @var array<string, int>
     */
    public readonly array $conditionSetIdsByKey;

    /**
     * What an earlier batch of this import recorded for each of the recipe's
     * sets, by recipe key, so a later batch can add to a row: the enrollers
     * batch says who starts from a kept set, and that nothing uses a set
     * whose enrollers weren't set up.
     *
     * @var array<string, array{key: string, name: string, outcome: string, reason: string|null, setId: int|null}>
     */
    public readonly array $conditionSetResultsByKey;

    /**
     * The import job this broadcast belongs to, or null for a recipe applied
     * in one broadcast with no job. A listener marks what it makes with it,
     * so a phase the job runs again finds its own records and does not take
     * them for an earlier apply's.
     */
    public readonly ?string $jobId;

    /**
     * @param array<string, int> $programIdsByKey
     * @param array<string, int> $programGroupIdsByKey
     * @param array<string, int> $distributorIdsByKey
     * @param array<string, int> $collaboratorGroupIdsByKey
     * @param array<string, int> $collaboratorIdsByKey
     * @param array<string, int> $conditionSetIdsByKey
     * @param array<string, array{key: string, name: string, outcome: string, reason: string|null, setId: int|null}> $conditionSetResultsByKey
     */
    public function __construct(
        ?string $stanza = null,
        int $offset = 0,
        int $limit = PHP_INT_MAX,
        array $programIdsByKey = [],
        array $programGroupIdsByKey = [],
        array $distributorIdsByKey = [],
        array $collaboratorGroupIdsByKey = [],
        array $collaboratorIdsByKey = [],
        ?int $actorId = null,
        ?RecipeVariableAnswers $variableAnswers = null,
        array $conditionSetIdsByKey = [],
        array $conditionSetResultsByKey = [],
        ?string $jobId = null,
    ) {
        $this->stanza = $stanza;
        $this->offset = max(0, $offset);
        $this->limit = max(0, $limit);
        $this->programIdsByKey = $programIdsByKey;
        $this->programGroupIdsByKey = $programGroupIdsByKey;
        $this->distributorIdsByKey = $distributorIdsByKey;
        $this->collaboratorGroupIdsByKey = $collaboratorGroupIdsByKey;
        $this->collaboratorIdsByKey = $collaboratorIdsByKey;
        $this->actorId = $actorId !== null && $actorId > 0 ? $actorId : null;
        $this->variableAnswers = $variableAnswers ?? new RecipeVariableAnswers();
        $this->conditionSetIdsByKey = $conditionSetIdsByKey;
        $this->conditionSetResultsByKey = $conditionSetResultsByKey;
        $this->jobId = $jobId !== null && $jobId !== '' ? $jobId : null;
    }

    public function isInBatch(string $stanza): bool
    {
        return $this->stanza === null || $this->stanza === $stanza;
    }

    /**
     * Return the page of items a listener should process in this broadcast.
     * Small stanzas (no batching) pass through unchanged; large stanzas
     * receive [offset, offset + limit).
     *
     * @template T
     * @param array<array-key, T> $items
     * @return array<array-key, T>
     */
    public function sliceForBatch(string $stanza, array $items): array
    {
        if (!$this->isInBatch($stanza)) {
            return [];
        }
        if ($this->stanza === null) {
            return $items;
        }
        return array_slice($items, $this->offset, $this->limit, true);
    }
}
