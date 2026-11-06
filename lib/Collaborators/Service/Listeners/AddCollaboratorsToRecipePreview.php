<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `collaborators` section to a recipe preview.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddCollaboratorsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $entries = $event->payload->getCollaborators();
        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE, true) as $key => $data) {
            $email = $this->stringField($data, 'email', '');
            // The recipe format names a collaborator by `fullName`.
            $displayName = trim($this->stringField($data, 'fullName', ''));

            $samples[] = [
                'key' => (string) $key,
                'name' => CollaboratorDisplayName::fromParts($displayName, $email, null, CollaboratorDisplayName::MERCHANT),
                'meta' => $this->compactStrings([
                    $displayName !== '' ? $email : '',
                    $this->stringField($data, 'status', 'active'),
                ]),
            ];
        }

        $event->addSection(new RecipePreviewSection(
            'collaborators',
            'Collaborators',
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
