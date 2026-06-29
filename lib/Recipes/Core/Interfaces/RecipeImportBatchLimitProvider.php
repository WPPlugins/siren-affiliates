<?php

namespace Siren\Recipes\Core\Interfaces;

/**
 * Resolves per-batch item limits for the recipe import executor.
 *
 * Hosts with more PHP execution-time headroom than the defaults assume
 * can raise the batch sizes to speed up large imports. Platforms
 * expose their own extension seam (WordPress filters, environment
 * variables, config tables); the executor stays config-free by
 * depending only on this contract. Default values live on the
 * provider implementation, not on the executor.
 */
interface RecipeImportBatchLimitProvider
{
    public function collaboratorBatchLimit(): int;

    public function mappingBatchLimit(): int;
}
