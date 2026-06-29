<?php

namespace Siren\Recipes\Core\Interfaces;

/**
 * Provides the secret key used for verifying recipe JWT tokens.
 *
 * Implementations determine where the secret comes from (environment variable,
 * config store, etc.).
 *
 * @see \Siren\Recipes\Service\Providers\EnvironmentRecipeSecretProvider
 */
interface RecipeSecretProvider
{
    /**
     * Returns the secret key for recipe JWT verification.
     *
     * @return string The secret key
     * @throws \RuntimeException When the secret is not configured
     */
    public function getRecipeJwtSecret(): string;
}
