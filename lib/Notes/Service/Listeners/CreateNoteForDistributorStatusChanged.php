<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Events\DistributorStatusChanged;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a distributor's status changes.
 *
 * Listens to DistributorStatusChanged events and creates a note with
 * the distributor as the sole source.
 *
 * @see \Siren\Distributions\Core\Events\DistributorStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForDistributorStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the DistributorStatusChanged event by creating a note with the distributor as source.
     *
     * @param DistributorStatusChanged $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof DistributorStatusChanged) {
            return;
        }

        $distributorId = $event->getDistributorId();

        $sources = [
            ['sourceId' => $distributorId, 'sourceType' => 'distributor'],
        ];

        try {
            $this->noteCreateService->createNote(
                'distributor_status_changed',
                'distributor',
                $distributorId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
