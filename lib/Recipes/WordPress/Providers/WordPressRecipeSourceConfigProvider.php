<?php

namespace Siren\Recipes\WordPress\Providers;

use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;

/**
 * WordPress plugin entry files define {@see SIREN_BEACON_URL} as the
 * canonical Beacon endpoint (compile-time, same pattern as
 * SIREN_AUTH_SERVICE_URL). Reading it from a Service-layer provider would
 * invert the nomadic dependency arrow, so the WP-specific lookup lives
 * here in the platform tier.
 */
class WordPressRecipeSourceConfigProvider implements RecipeSourceConfigProvider
{
    public function getBeaconBaseUrl(): string
    {
        if (!defined('SIREN_BEACON_URL')) {
            throw new \RuntimeException(
                'SIREN_BEACON_URL is not defined. The plugin entry file should declare it.'
            );
        }
        return rtrim((string) \SIREN_BEACON_URL, '/');
    }
}
