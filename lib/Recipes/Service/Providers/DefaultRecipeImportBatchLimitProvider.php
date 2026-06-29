<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Recipes\Core\Interfaces\RecipeImportBatchLimitProvider;

/**
 * Default provider; used on platforms (SaaS, integration tests) that
 * don't supply their own batch-limit customization seam. Ships the
 * baseline limits tuned against Action Scheduler's 30-second web-
 * context time limit at ~4 collaborators/sec on shared hosting:
 * 100 collaborators per pass leaves comfortable headroom, and
 * mappings — being lighter junction inserts — drain 250 per pass.
 *
 * Platform providers (e.g. the WordPress filter-backed override) are
 * free to multiply or cap these numbers; the executor never sees the
 * constants directly.
 */
class DefaultRecipeImportBatchLimitProvider implements RecipeImportBatchLimitProvider
{
    public const DEFAULT_COLLABORATORS = 100;
    public const DEFAULT_MAPPINGS = 250;

    public function collaboratorBatchLimit(): int
    {
        return self::DEFAULT_COLLABORATORS;
    }

    public function mappingBatchLimit(): int
    {
        return self::DEFAULT_MAPPINGS;
    }
}
