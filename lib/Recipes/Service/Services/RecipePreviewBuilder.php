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
     *     sections: list<array<string, mixed>>,
     *     variables: list<array{key: string, type: string, name: string, help: string|null}>
     * }
     */
    public function build(RecipePayload $payload): array
    {
        $event = new RecipePreviewRequested($payload);
        $this->events->broadcast($event);

        $sections = array_map(
            static function (RecipePreviewSection $section) use ($event): array {
                $built = [
                    'type' => $section->type,
                    'label' => $section->label,
                    'count' => $section->count,
                    'samples' => $section->samples,
                    'category' => $section->category,
                ];
                $entries = $event->getEntries($section->type);

                // Said only about the entries something was said about, so
                // a recipe with nothing to report keeps its small preview.
                if ($entries !== []) {
                    $built['entries'] = $entries;
                }

                return $built + $event->getSectionDetails($section->type);
            },
            $event->getSections(),
        );

        return [
            'name' => $payload->getName(),
            'description' => $payload->getDescription(),
            'version' => $payload->getVersion(),
            'sections' => $sections,
            'variables' => $this->variablesOf($payload),
        ];
    }

    /**
     * The records the recipe asks the importer to choose, in recipe order,
     * so the import wizard can ask about each before anyone answers. The
     * preview checks no answers.
     *
     * @return list<array{key: string, type: string, name: string, help: string|null}>
     */
    protected function variablesOf(RecipePayload $payload): array
    {
        $variables = [];

        foreach ($payload->getVariables() as $key => $variable) {
            $variables[] = [
                'key' => (string) $key,
                'type' => is_string($variable['type'] ?? null) ? $variable['type'] : '',
                'name' => is_string($variable['name'] ?? null) ? $variable['name'] : (string) $key,
                'help' => is_string($variable['help'] ?? null) ? $variable['help'] : null,
            ];
        }

        return $variables;
    }
}
