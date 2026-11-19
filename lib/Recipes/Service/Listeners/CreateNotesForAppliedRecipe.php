<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Listeners\RegisterSetupNoteBlueprints as Setup;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Throwable;

/**
 * Notes a recipe import once it has finished: one note naming the recipe and
 * what it created, and a note on each program and distributor it created
 * saying which recipe it came from.
 *
 * The recipe's note links every program and distributor it created, so it
 * shows in their activity and in "Activity for all programs". It runs on the
 * import's last pass, after every record is in place. An import run in one
 * pass, with no batches, is noted the same way.
 *
 * Each note links the member who applied the recipe and reads "by" them.
 * The import runs as a background job, so the member comes from the event
 * ({@see RecipeApplyRequested::getActorId()}), never from whoever is signed
 * in when a batch runs. An import no member applied reads "by the system".
 *
 * A failed note is logged and never fails the import.
 *
 * @implements CanHandle<Event>
 */
class CreateNotesForAppliedRecipe implements CanHandle
{
    /** What `{recipeName}` reads for a recipe with no name. */
    public const UNNAMED = 'with no name';

    /** The most records the recipe's own note links, so a large import's note stays small. */
    public const LINKED_RECORDS = 20;

    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested || !$event->isInBatch('finalize')) {
            return;
        }

        $name = trim($event->getPayload()->getName());
        $recipe = ['recipeName' => $name !== '' ? $name : self::UNNAMED] + $this->member->detailsForId($event->getActorId());
        $actor = $this->member->sourcesForId($event->getActorId());

        $programs = $this->ids($event->getContext()->programIdsByKey, $event->getCreatedPrograms());
        $distributors = $this->ids($event->getContext()->distributorIdsByKey, $event->getCreatedDistributors());
        $collaborators = count($event->getContext()->collaboratorIdsByKey + $event->getCreatedCollaborators());

        $sources = [];
        foreach ($programs as $id) {
            $sources[] = ['sourceId' => $id, 'sourceType' => 'program'];
        }
        foreach ($distributors as $id) {
            $sources[] = ['sourceId' => $id, 'sourceType' => 'distributor'];
        }

        $first = $sources[0] ?? null;
        $this->note(
            Setup::RECIPE_IMPORTED,
            $first['sourceType'] ?? 'recipe',
            $first['sourceId'] ?? 0,
            [...array_slice($sources, 0, self::LINKED_RECORDS), ...$actor],
            $recipe + ['createdSummary' => self::summary(count($programs), count($distributors), $collaborators)]
        );

        foreach ($programs as $id) {
            $this->note(Setup::PROGRAM_CREATED_FROM_RECIPE, 'program', $id, [['sourceId' => $id, 'sourceType' => 'program'], ...$actor], $recipe);
        }

        foreach ($distributors as $id) {
            $this->note(Setup::DISTRIBUTOR_CREATED_FROM_RECIPE, 'distributor', $id, [['sourceId' => $id, 'sourceType' => 'distributor'], ...$actor], $recipe);
        }
    }

    /**
     * What a recipe created, in words: "1 program, 1 distributor and 3
     * collaborators", or "nothing new".
     */
    public static function summary(int $programs, int $distributors, int $collaborators): string
    {
        $parts = [];

        foreach ([[$programs, 'program', 'programs'], [$distributors, 'distributor', 'distributors'], [$collaborators, 'collaborator', 'collaborators']] as [$count, $one, $many]) {
            if ($count > 0) {
                $parts[] = $count . ' ' . ($count === 1 ? $one : $many);
            }
        }

        if ($parts === []) {
            return 'nothing new';
        }

        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts) . ' and ' . $last;
    }

    /**
     * The ids of the records the import created: those earlier passes
     * recorded, and those this pass created.
     *
     * @param array<string, int> $byKey
     * @param array<string, object> $created
     * @return list<int>
     */
    protected function ids(array $byKey, array $created): array
    {
        $ids = array_map('intval', array_values($byKey));

        foreach ($created as $record) {
            if (method_exists($record, 'getId')) {
                $ids[] = (int) $record->getId();
            }
        }

        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    /**
     * @param list<array{sourceId: int, sourceType: string}> $sources
     * @param array<string, string> $details
     */
    protected function note(string $key, string $creationSource, int $creationSourceId, array $sources, array $details): void
    {
        try {
            $this->notes->createNote($key, $creationSource, $creationSourceId, $sources, $details);
        } catch (Throwable $e) {
            $this->logger->error('Could not note the recipe import: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
