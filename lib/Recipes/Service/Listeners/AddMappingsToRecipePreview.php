<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `mappings` section to a recipe preview by summarising
 * the external-id mappings carried on the payload.
 *
 * Mappings have no export counterpart — they're consumed by the recipe
 * importer but not round-tripped through the export side.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddMappingsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $entries = $event->payload->getMappings();
        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE) as $index => $data) {
            $localType = $this->stringField($data, 'localType', '');
            $externalType = $this->stringField($data, 'externalType', '');
            $externalId = $this->stringField($data, 'externalId', '');
            $samples[] = [
                'key' => (string) $index,
                'name' => $localType . ' → ' . $externalType,
                'meta' => $this->compactStrings([
                    $externalId !== '' ? 'external: ' . $externalId : '',
                ]),
            ];
        }

        $event->addSection(new RecipePreviewSection(
            'mappings',
            'External mappings',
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

    /**
     * @param list<string> $values
     * @return list<string>
     */
    protected function compactStrings(array $values): array
    {
        return array_values(array_filter($values, static fn (string $v) => $v !== ''));
    }
}
