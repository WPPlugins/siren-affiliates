<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `programGroups` section to a recipe preview.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddProgramGroupsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $entries = $event->payload->getProgramGroups();
        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE, true) as $key => $data) {
            $programs = $data['programs'] ?? null;
            $programCount = is_array($programs) ? count($programs) : 0;
            $samples[] = [
                'key' => (string) $key,
                'name' => $this->stringField($data, 'name', (string) $key),
                'meta' => [
                    $programCount . ' ' . ($programCount === 1 ? 'program' : 'programs'),
                ],
            ];
        }

        $event->addSection(new RecipePreviewSection(
            'programGroups',
            'Program Groups',
            count($entries),
            $samples,
        ));
    }

    /**
     * @param array<mixed> $data
     */
    protected function stringField(array $data, string $key, string $default): string
    {
        $value = $data[$key] ?? null;
        if (is_string($value)) {
            return $value;
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        return $default;
    }
}
