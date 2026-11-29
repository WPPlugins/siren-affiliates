<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Support\ShippedCode;
use Siren\Programs\Service\Listeners\AddFormerProgramGroupsNotice;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Reports each enroller and each condition set a recipe carries as skipped,
 * on a build that has neither: Lite, Essentials and the connector. The rest
 * of the recipe applies as it would anywhere. Each entry still counts as
 * handled, so the import's progress reaches its total.
 *
 * The Recipes initializer registers it only where
 * {@see \Siren\Plus\Service\Enrollers\Listeners\CreateRecipeEnrollers} does
 * not ship, so exactly one of the two answers for a recipe's enrollers on
 * every build. It needs no enroller class.
 *
 * In a preview it adds the `conditionSets` and `enrollers` sections,
 * `will-skip`, with each entry named and the same reason in the future
 * tense, so the preview counts what the recipe carries and says before the
 * import what the import will say after.
 *
 * The reason says this edition has no enrollers, or no condition sets. A
 * paid edition, one that ships program groups, adds that Siren Plus
 * includes them. The free plugin names no other edition.
 *
 * @implements CanHandle<RecipeApplyRequested|RecipePreviewRequested>
 * @see docs/architecture/enrollers-in-recipes.md
 */
class SkipRecipeEnrollers implements CanHandle
{
    /** The title of the preview section for enrollers an import won't set up, as a build with enrollers titles it too. */
    public const LABEL = 'Enrollers that won\'t be set up';

    /** The title of the preview section for condition sets an import won't set up. */
    public const CONDITION_SETS_LABEL = 'Condition sets that won\'t be set up';

    /** The most enrollers the preview names. */
    public const SAMPLES = 10;

    /**
     * @param Event $event The RecipeApplyRequested or RecipePreviewRequested event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof RecipePreviewRequested) {
            $this->preview($event);

            return;
        }

        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if ($event->isInBatch('conditionSets')) {
            foreach ($event->getPayload()->getConditionSets() as $key => $entry) {
                $key = (string) $key;
                $name = is_string($entry['name'] ?? null) && $entry['name'] !== '' ? $entry['name'] : $key;

                $event->recordConditionSetResult($key, $name, 'skipped', self::conditionSetReason($name));
                $event->reportProgress('conditionSets', 1);
            }
        }

        if (!$event->isInBatch('enrollers')) {
            return;
        }

        foreach ($event->getPayload()->getEnrollers() as $key => $entry) {
            $key = (string) $key;
            $name = is_string($entry['name'] ?? null) && $entry['name'] !== '' ? $entry['name'] : $key;

            $event->recordEnrollerResult($key, $name, 'skipped', self::reason($name));
            $event->reportProgress('enrollers', 1);
        }
    }

    protected function preview(RecipePreviewRequested $event): void
    {
        $this->previewSkipped($event, 'conditionSets', self::CONDITION_SETS_LABEL, $event->payload->getConditionSets(), 'condition sets');
        $this->previewSkipped($event, 'enrollers', self::LABEL, $event->payload->getEnrollers(), 'enrollers');
    }

    /**
     * One `will-skip` section naming each entry with the edition's reason in
     * the future tense, or none when the recipe carries no such entry.
     *
     * @param array<array-key, array<mixed>> $entries
     */
    protected function previewSkipped(RecipePreviewRequested $event, string $type, string $label, array $entries, string $noun): void
    {
        if ($entries === []) {
            return;
        }

        $samples = [];

        foreach (array_slice($entries, 0, self::SAMPLES, true) as $key => $entry) {
            $name = is_string($entry['name'] ?? null) && $entry['name'] !== '' ? $entry['name'] : (string) $key;
            $samples[] = [
                'key' => (string) $key,
                'name' => $name,
                'meta' => [sprintf('This edition of Siren doesn\'t include %s, so "%s" won\'t be set up.', $noun, $name) . self::editionWithThem()],
            ];
        }

        $event->addSection(new RecipePreviewSection($type, $label, count($entries), $samples, 'will-skip'));
    }

    /**
     * Why an enroller wasn't set up on a build without enrollers. The import
     * job gives the same reason to an entry no listener answered.
     */
    public static function reason(string $name): string
    {
        return sprintf('This edition of Siren doesn\'t include enrollers, so "%s" wasn\'t set up.', $name) . self::editionWithThem();
    }

    /**
     * Why a condition set wasn't set up on a build without condition sets.
     * The import job gives the same reason to an entry no listener answered.
     */
    public static function conditionSetReason(string $name): string
    {
        return sprintf('This edition of Siren doesn\'t include condition sets, so "%s" wasn\'t set up.', $name) . self::editionWithThem();
    }

    /**
     * The sentence that names the edition with enrollers, on a paid edition
     * only. The free plugin ships no program groups, and says nothing more.
     */
    protected static function editionWithThem(): string
    {
        return ShippedCode::has(AddFormerProgramGroupsNotice::PROGRAM_GROUPS) ? ' Siren Plus includes them.' : '';
    }
}
