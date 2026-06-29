<?php

namespace Siren\Recipes\WordPress\Providers;

use Siren\Recipes\Core\Interfaces\RecipeImportBatchLimitProvider;
use Siren\Recipes\Service\Providers\DefaultRecipeImportBatchLimitProvider;

/**
 * WordPress implementation that exposes batch-limit tuning through
 * `apply_filters` hooks, keeping the nomadic Service-layer executor
 * free of any WordPress API references.
 *
 * Hooks:
 * - `siren_recipe_import_collaborator_batch_limit`
 * - `siren_recipe_import_mapping_batch_limit`
 *
 * Defaults come from {@see DefaultRecipeImportBatchLimitProvider}
 * so the fallback value is the same whether a filter is attached or
 * not.
 */
class WordPressRecipeImportBatchLimitProvider implements RecipeImportBatchLimitProvider
{
    public function collaboratorBatchLimit(): int
    {
        return $this->filtered(
            'siren_recipe_import_collaborator_batch_limit',
            DefaultRecipeImportBatchLimitProvider::DEFAULT_COLLABORATORS
        );
    }

    public function mappingBatchLimit(): int
    {
        return $this->filtered(
            'siren_recipe_import_mapping_batch_limit',
            DefaultRecipeImportBatchLimitProvider::DEFAULT_MAPPINGS
        );
    }

    private function filtered(string $hook, int $default): int
    {
        $value = \apply_filters($hook, $default);
        if (!is_numeric($value)) {
            return $default;
        }
        $intValue = (int) $value;
        return $intValue > 0 ? $intValue : $default;
    }
}
