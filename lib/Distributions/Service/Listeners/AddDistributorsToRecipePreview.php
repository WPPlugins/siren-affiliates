<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `distributors` section to a recipe preview.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddDistributorsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $entries = $event->payload->getDistributors();
        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE, true) as $key => $data) {
            $samples[] = [
                'key' => (string) $key,
                'name' => $this->stringField($data, 'name', (string) $key),
                'meta' => $this->compactStrings([
                    $this->stringField($data, 'distributionResolver', ''),
                    $this->stringField($data, 'status', 'active'),
                ]),
            ];
        }

        $event->addSection(new RecipePreviewSection(
            'distributors',
            'Distributors',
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
