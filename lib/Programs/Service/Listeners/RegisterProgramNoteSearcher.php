<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * Teaches the Notes search system how to match against Program records.
 *
 * @see \Siren\Notes\Core\Events\NoteSearchRegistryInitiated
 */
class RegisterProgramNoteSearcher implements CanHandle
{
    protected ProgramDatastore $programs;
    protected NoteSourceDatastore $noteSources;

    public function __construct(ProgramDatastore $programs, NoteSourceDatastore $noteSources)
    {
        $this->programs = $programs;
        $this->noteSources = $noteSources;
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('program', function (string $term): array {
            $like = '%' . $term . '%';

            $ids = [];
            foreach (['name', 'description'] as $column) {
                /** @var Program[] $matches */
                $matches = $this->programs->andWhere([
                    ['column' => $column, 'operator' => 'LIKE', 'value' => $like],
                ]);
                foreach ($matches as $program) {
                    $ids[$program->getId()] = true;
                }
            }

            if (empty($ids)) {
                return [];
            }

            return $this->noteSources->getNoteIdsForSources(array_keys($ids), 'program');
        });
    }
}
