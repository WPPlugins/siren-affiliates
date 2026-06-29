<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;

/**
 * Registers a searcher that matches against the raw blueprint key stored on
 * each note (`content`). Lets users find notes of a given type — e.g.
 * "payout_created" — without needing a related entity to match.
 */
class RegisterBlueprintKeyNoteSearcher implements CanHandle
{
    protected NoteDatastore $notes;

    public function __construct(NoteDatastore $notes)
    {
        $this->notes = $notes;
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('_blueprint', function (string $term): array {
            $matches = $this->notes->andWhere([
                ['column' => 'content', 'operator' => 'LIKE', 'value' => '%' . $term . '%'],
            ]);

            return array_map(static fn ($note) => $note->getId(), $matches);
        });
    }
}
