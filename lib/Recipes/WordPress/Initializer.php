<?php

namespace Siren\Recipes\WordPress;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Recipes\Core\Interfaces\RecipeImportBatchLimitProvider;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;
use Siren\Recipes\WordPress\Providers\WordPressRecipeImportBatchLimitProvider;
use Siren\Recipes\WordPress\Providers\WordPressRecipeSourceConfigProvider;

/**
 * WordPress initializer for the Recipes domain.
 *
 * Binds platform-specific implementations (those reaching into WordPress APIs
 * like `apply_filters`) over the Service-layer defaults.
 */
class Initializer implements HasClassDefinitions
{
    /**
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            WordPressRecipeImportBatchLimitProvider::class => RecipeImportBatchLimitProvider::class,
            WordPressRecipeSourceConfigProvider::class => RecipeSourceConfigProvider::class,
        ];
    }
}
