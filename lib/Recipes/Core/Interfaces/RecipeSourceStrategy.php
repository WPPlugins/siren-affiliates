<?php

namespace Siren\Recipes\Core\Interfaces;

use Siren\Recipes\Core\Exceptions\RecipeFetchException;

/**
 * Strategy for fetching recipe JSON by ID from an external source.
 *
 * Platform layer implements this to retrieve fully-formed recipe payloads
 * from sirenaffiliates.com or other external recipe sources.
 */
interface RecipeSourceStrategy
{
    /**
     * Fetch a recipe payload by ID from the external recipe source.
     *
     * @param string $recipeId The unique identifier for the recipe.
     * @return array The decoded recipe JSON as a PHP array.
     * @throws RecipeFetchException If the fetch fails due to network, auth, or data issues.
     */
    public function fetch(string $recipeId): array;
}
