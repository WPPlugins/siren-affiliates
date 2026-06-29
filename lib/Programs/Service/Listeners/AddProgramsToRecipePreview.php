<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `programs` section to a recipe preview by summarising
 * the supplied payload.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddProgramsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $entries = $event->payload->getPrograms();
        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE, true) as $key => $data) {
            $samples[] = [
                'key' => (string) $key,
                'name' => $this->stringField($data, 'name', (string) $key),
                'meta' => $this->compactStrings([
                    $this->describeIncentive($data),
                    $this->stringField($data, 'status', 'active'),
                ]),
            ];
        }

        $event->addSection(new RecipePreviewSection(
            'programs',
            'Programs',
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

    /**
     * @param array<mixed> $programData
     */
    protected function describeIncentive(array $programData): string
    {
        $type = $this->stringField($programData, 'incentiveType', '');
        $args = $programData['incentiveArgs'] ?? null;
        if (!is_array($args)) {
            return $type;
        }

        if (isset($args['amount']) && is_numeric($args['amount'])) {
            $unit = $this->stringField($programData, 'units', '');
            return trim($type . ' ' . $args['amount'] . ' ' . $unit);
        }

        if (isset($args['percentage']) && is_numeric($args['percentage'])) {
            return trim($type . ' ' . $args['percentage'] . '%');
        }

        return $type;
    }
}
