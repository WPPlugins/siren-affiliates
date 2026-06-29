<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePayload;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Builds the preview response for a validated recipe payload.
 *
 * Broadcasts {@see RecipePreviewRequested} so each contributing domain can
 * add a section summarising what it would create. The projection happens
 * here — contributors supply {@see RecipePreviewSection} DTOs and the
 * builder flattens them into the JSON-friendly array the UI consumes.
 *
 * @see \Siren\Recipes\Service\Rest\PreviewRecipe
 */
class RecipePreviewBuilder
{
    public function __construct(
        protected EventStrategy $events,
    ) {
    }

    /**
     * @return array{
     *     name: string,
     *     description: string,
     *     version: int,
     *     sections: list<array{type: string, label: string, count: int, samples: list<array{key: string, name: string, meta: list<string>}>, category: string}>
     * }
     */
    public function build(RecipePayload $payload): array
    {
        $event = new RecipePreviewRequested($payload);
        $this->events->broadcast($event);

        $sections = array_map(
            static fn (RecipePreviewSection $section) => [
                'type' => $section->type,
                'label' => $section->label,
                'count' => $section->count,
                'samples' => $section->samples,
                'category' => $section->category,
            ],
            $event->getSections(),
        );

        return [
            'name' => $payload->getName(),
            'description' => $payload->getDescription(),
            'version' => $payload->getVersion(),
            'sections' => $sections,
        ];
    }
}
