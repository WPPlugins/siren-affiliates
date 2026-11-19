<?php

namespace Siren\Recipes\Service\Services;

use Siren\Recipes\Core\Models\RecipeImportOptions;

/**
 * Splits a recipe request into the recipe and its import options, and shapes
 * the recipe the way the options ask.
 *
 * The apply and preview routes and the validation middleware all read the
 * recipe through here, so each one sees the same recipe: options taken off,
 * sample people left out when the import is configuration only, and programs
 * and distributors set inactive when it is paused. Doing it on the server
 * means every caller gets the same result and none has to remember to strip
 * the samples itself.
 */
class RecipeImportRequestReader
{
    /** Prefix on the job's idempotency key, so recipe imports never share a key with other jobs. */
    public const KEY_PREFIX = 'recipe-import:';

    /**
     * The import options the request carries. Anything that is not a clear
     * yes counts as no.
     *
     * @param array<mixed> $params
     */
    public function options(array $params): RecipeImportOptions
    {
        $key = $params[RecipeImportOptions::IMPORT_KEY_PARAM] ?? null;
        $key = is_string($key) || is_int($key) ? trim((string) $key) : '';

        return new RecipeImportOptions(
            $this->flag($params[RecipeImportOptions::CONFIGURATION_ONLY_PARAM] ?? null),
            $this->flag($params[RecipeImportOptions::PAUSED_PARAM] ?? null),
            $key === '' ? null : substr($key, 0, RecipeImportOptions::MAX_IMPORT_KEY_LENGTH),
            RecipeImportOptions::sourceFrom($params[RecipeImportOptions::SOURCE_PARAM] ?? null),
            RecipeImportOptions::variableAnswersFrom($params[RecipeImportOptions::VARIABLE_ANSWERS_PARAM] ?? null)
        );
    }

    /**
     * The recipe the request carries, shaped by its options.
     *
     * @param array<mixed> $params
     * @return array<mixed>
     */
    public function recipe(array $params): array
    {
        $options = $this->options($params);
        $recipe = array_diff_key($params, array_flip(RecipeImportOptions::PARAMS));

        return $this->shape($recipe, $options);
    }

    /**
     * A recipe with the options applied.
     *
     * @param array<mixed> $recipe
     * @return array<mixed>
     */
    public function shape(array $recipe, RecipeImportOptions $options): array
    {
        if ($options->configurationOnly) {
            unset($recipe['collaborators'], $recipe['mappings']);

            if (is_array($recipe['collaboratorGroups'] ?? null)) {
                foreach ($recipe['collaboratorGroups'] as $key => $group) {
                    if (is_array($group)) {
                        unset($group['members']);
                        $recipe['collaboratorGroups'][$key] = $group;
                    }
                }
            }
        }

        if ($options->paused) {
            foreach (['programs', 'distributors'] as $stanza) {
                if (!is_array($recipe[$stanza] ?? null)) {
                    continue;
                }

                foreach ($recipe[$stanza] as $key => $entity) {
                    if (is_array($entity)) {
                        $entity['status'] = 'inactive';
                        $recipe[$stanza][$key] = $entity;
                    }
                }
            }
        }

        return $recipe;
    }

    /**
     * The key that names this import for the once-per-org guard, or null
     * when the caller named none. Only a named import is guarded. An apply
     * with no key runs every time, because applying a recipe again is how a
     * merchant updates the parts that apply as updates.
     */
    public function importKey(RecipeImportOptions $options): ?string
    {
        return $options->importKey === null ? null : self::KEY_PREFIX . $options->importKey;
    }

    /**
     * @param mixed $value
     */
    protected function flag($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'yes'], true);
    }
}
