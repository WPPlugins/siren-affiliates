<?php

namespace Siren\Recipes\Core\Interfaces;

/**
 * Provides configuration for the external recipe source (Beacon).
 *
 * Platform tiers provide their own implementations: WordPress reads the
 * compile-time `SIREN_BEACON_URL` constant, SaaS reads `$_ENV['BEACON_URL']`.
 *
 * @see \Siren\Recipes\WordPress\Providers\WordPressRecipeSourceConfigProvider
 * @see \Siren\SaaS\Providers\SaaSRecipeSourceConfigProvider
 */
interface RecipeSourceConfigProvider
{
    /**
     * Returns the base URL of the Beacon recipe API.
     *
     * @return string The base URL (e.g. "https://beacon.sirenaffiliates.com/beacon/v1")
     * @throws \RuntimeException When the URL is not configured
     */
    public function getBeaconBaseUrl(): string;
}
