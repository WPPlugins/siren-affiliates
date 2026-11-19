<?php

namespace Siren\Recipes\Core\Models;

/**
 * The record each of a recipe's variables ties to on this site, once the
 * answers have been checked
 * ({@see \Siren\Recipes\Service\Services\RecipeVariableAnswerResolver}).
 *
 * The recipe import job's setup phase resolves them and hands them to the
 * {@see RecipeApplyContext} of each batch it runs, so
 * {@see \Siren\Recipes\Core\Events\RecipeApplyRequested::getProgramIdForKey()}
 * and getProgramGroupIdForKey() resolve a variable's identifier exactly as
 * they resolve a key the recipe created. They are kept apart from the maps
 * of created records, so nothing counts or notes an answered record as one
 * the import created.
 *
 * Only a distributor's program limit may name a variable, and distributors
 * are created whole in the setup phase, so no later phase needs the answers.
 * The job's result keeps only a read-only list of the linked records for the
 * result screen ({@see \Siren\Recipes\Service\Services\RecipeVariableAnswerResolver::linkedRecords()}).
 */
final class RecipeVariableAnswers
{
    /**
     * @param array<string, array{type: string, id: int}> $byKey By variable identifier.
     */
    public function __construct(
        public readonly array $byKey = []
    ) {
    }

    /**
     * The id the variable `$key` ties to, when it is a variable of `$type`.
     * Null for a key no answer holds and for an answer of another type, so a
     * `program` variable never resolves through getProgramGroupIdForKey().
     */
    public function idFor(string $type, string $key): ?int
    {
        $answer = $this->byKey[$key] ?? null;

        return $answer !== null && $answer['type'] === $type ? $answer['id'] : null;
    }
}
