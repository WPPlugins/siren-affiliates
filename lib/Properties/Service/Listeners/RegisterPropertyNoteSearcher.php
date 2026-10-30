<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;

/**
 * Lets a search of any activity feed find notes by a Property's name or
 * address, as it finds them by a program's or a collaborator's name.
 *
 * @see \Siren\Programs\Service\Listeners\RegisterProgramNoteSearcher
 * @implements CanHandle<NoteSearchRegistryInitiated>
 */
class RegisterPropertyNoteSearcher implements CanHandle
{
    public function __construct(
        protected PropertyDatastore $properties,
        protected NoteSourceDatastore $noteSources
    ) {
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('property', function (string $term): array {
            $like = '%' . $term . '%';
            $ids = [];

            foreach (['name', 'siteUrl'] as $column) {
                /** @var Property[] $matches */
                $matches = $this->properties->andWhere([
                    ['column' => $column, 'operator' => 'LIKE', 'value' => $like],
                ]);

                foreach ($matches as $property) {
                    $ids[$property->getId()] = true;
                }
            }

            return $ids === [] ? [] : $this->noteSources->getNoteIdsForSources(array_keys($ids), 'property');
        });
    }
}
