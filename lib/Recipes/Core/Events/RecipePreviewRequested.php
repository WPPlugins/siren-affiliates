<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Models\RecipePayload;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Mutable event broadcast by {@see \Siren\Recipes\Service\Services\RecipePreviewBuilder}
 * so each domain can contribute its own section to the preview output
 * without the builder hard-coding a list of stanzas.
 *
 * Listeners inspect {@see $payload}, build a {@see RecipePreviewSection}
 * summarising what would be created for their domain, and append via
 * {@see addSection}.
 */
final class RecipePreviewRequested implements Event
{
    /** @var list<RecipePreviewSection> */
    protected array $sections = [];

    public function __construct(
        public readonly RecipePayload $payload,
    ) {
    }

    public function addSection(RecipePreviewSection $section): void
    {
        $this->sections[] = $section;
    }

    /**
     * @return list<RecipePreviewSection>
     */
    public function getSections(): array
    {
        return $this->sections;
    }

    public static function getId(): string
    {
        return 'recipe_preview_requested';
    }
}
