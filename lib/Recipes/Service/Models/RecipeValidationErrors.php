<?php

namespace Siren\Recipes\Service\Models;

/**
 * Errors found in a recipe, in {@see \Siren\Recipes\Service\Services\RecipeSchemaValidator}'s shape.
 *
 * @phpstan-type RecipeError array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}
 */
final class RecipeValidationErrors
{
    /** @var list<RecipeError> */
    private array $errors = [];

    /**
     * @param array<int, RecipeError> $errors
     */
    public function add(array $errors): void
    {
        foreach ($errors as $error) {
            $this->errors[] = $error;
        }
    }

    /**
     * @return list<RecipeError>
     */
    public function all(): array
    {
        return $this->errors;
    }
}
