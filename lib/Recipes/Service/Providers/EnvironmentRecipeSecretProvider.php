<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Recipes\Core\Interfaces\RecipeSecretProvider;

/**
 * Provides the recipe JWT secret from environment variables.
 *
 * Reads the RECIPE_JWT_SECRET environment variable. Falls back to getenv()
 * for compatibility with different dotenv configurations.
 *
 * @see \Siren\SaaS\Providers\SecretProvider
 */
class EnvironmentRecipeSecretProvider implements RecipeSecretProvider
{
    /**
     * Returns the recipe JWT secret from the environment.
     *
     * @return string The secret key
     * @throws \RuntimeException When RECIPE_JWT_SECRET is not set
     */
    public function getRecipeJwtSecret(): string
    {
        $secret = $_ENV['RECIPE_JWT_SECRET'] ?? getenv('RECIPE_JWT_SECRET') ?: null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

        if (!$secret) {
            throw new \RuntimeException('RECIPE_JWT_SECRET environment variable is not set.');
        }

        return $secret;
    }
}
