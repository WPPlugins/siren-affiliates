<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;

/**
 * Teaches the Notes search system how to match against Collaborator records.
 *
 * Finds collaborators whose searchable fields match the term, then resolves
 * those collaborator ids to the set of notes linked via `note_sources`.
 * Because the join hits the live `collaborators` table at query time, the
 * search result reflects current state — renames are picked up immediately
 * without any sync bookkeeping.
 */
class RegisterCollaboratorNoteSearcher implements CanHandle
{
    protected CollaboratorDatastore $collaborators;
    protected NoteSourceDatastore $noteSources;

    public function __construct(CollaboratorDatastore $collaborators, NoteSourceDatastore $noteSources)
    {
        $this->collaborators = $collaborators;
        $this->noteSources = $noteSources;
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('collaborator', function (string $term): array {
            $like = '%' . $term . '%';

            // The clause builder's OR-group format is brittle for free-text
            // search, so we run one indexed AND query per searchable column
            // and union the ids in PHP. Each query is cheap and explicit.
            $ids = [];
            foreach (['fullName', 'nickname', 'email'] as $column) {
                /** @var Collaborator[] $matches */
                $matches = $this->collaborators->andWhere([
                    ['column' => $column, 'operator' => 'LIKE', 'value' => $like],
                ]);
                foreach ($matches as $collaborator) {
                    $ids[$collaborator->getId()] = true;
                }
            }

            if (empty($ids)) {
                return [];
            }

            return $this->noteSources->getNoteIdsForSources(array_keys($ids), 'collaborator');
        });
    }
}
