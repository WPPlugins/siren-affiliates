<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;

/**
 * Teaches the Notes search system how to match against Distributor records.
 *
 * @see \Siren\Notes\Core\Events\NoteSearchRegistryInitiated
 */
class RegisterDistributorNoteSearcher implements CanHandle
{
    public function __construct(
        protected DistributorDatastore $distributors,
        protected NoteSourceDatastore $noteSources
    ) {
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('distributor', function (string $term): array {
            $like = '%' . $term . '%';

            $ids = [];
            foreach (['name', 'description'] as $column) {
                /** @var Distributor[] $matches */
                $matches = $this->distributors->andWhere([
                    ['column' => $column, 'operator' => 'LIKE', 'value' => $like],
                ]);
                foreach ($matches as $distributor) {
                    $ids[$distributor->getId()] = true;
                }
            }

            if (empty($ids)) {
                return [];
            }

            return $this->noteSources->getNoteIdsForSources(array_keys($ids), 'distributor');
        });
    }
}
