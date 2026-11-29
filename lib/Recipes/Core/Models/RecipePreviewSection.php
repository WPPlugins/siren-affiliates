<?php

namespace Siren\Recipes\Core\Models;

/**
 * Immutable section added to the recipe preview payload by each contributing
 * domain. Contributors append these via
 * {@see \Siren\Recipes\Core\Events\RecipePreviewRequested::addSection}.
 *
 * Samples are size-bounded (the builder typically caps at a handful per
 * section) so a recipe with 100K collaborators still returns a preview
 * payload measured in kilobytes.
 *
 * A sample may carry `status`, the status what it creates arrives with,
 * and `enabled`, true when that status acts, which the review step reads
 * instead of the words in `meta`.
 */
final class RecipePreviewSection
{
    public const CATEGORY_READY = 'ready';

    public readonly string $type;
    public readonly string $label;
    public readonly int $count;

    /** @var list<array{key: string, name: string, meta: list<string>, enabled?: bool, status?: string}> */
    public readonly array $samples;

    public readonly string $category;

    /**
     * @param list<array{key: string, name: string, meta: list<string>, enabled?: bool, status?: string}> $samples
     */
    public function __construct(
        string $type,
        string $label,
        int $count,
        array $samples,
        string $category = self::CATEGORY_READY,
    ) {
        $this->type = $type;
        $this->label = $label;
        $this->count = $count;
        $this->samples = $samples;
        $this->category = $category;
    }
}
