<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Interfaces\RecipeSourceStrategy;

/**
 * Null implementation of RecipeSourceStrategy.
 *
 * Always throws a clear error message. Acts as a safe default so the DI
 * container can resolve RecipeSourceStrategy without crashing, while making
 * it obvious that a real implementation must be configured.
 *
 * @see \Siren\Recipes\Core\Interfaces\RecipeSourceStrategy
 */
class NullRecipeSourceStrategy implements RecipeSourceStrategy
{
    /**
     * Always throws because no real recipe source is configured.
     *
     * @param string $recipeId The recipe identifier (unused)
     * @return array Never returns
     * @throws RecipeFetchException Always, with an explanatory message
     */
    public function fetch(string $recipeId): array
    {
        throw new RecipeFetchException(
            'Recipe source is not configured. Set up a RecipeSourceStrategy implementation to enable recipe fetching.'
        );
    }
}
