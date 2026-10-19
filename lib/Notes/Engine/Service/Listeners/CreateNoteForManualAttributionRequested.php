<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when an admin manually attributes a transaction to a collaborator.
 *
 * Captures the collaborator, transaction, and opportunity as note sources so the
 * audit trail appears in all three timelines.
 *
 * @see \Siren\Conversions\Core\Events\ManualAttributionRequested
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForManualAttributionRequested implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ManualAttributionRequested $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $collaborator = $event->collaborator;
        $transaction = $event->transaction;
        $opportunity = $event->opportunity;

        $sources = [
            ['sourceId' => $collaborator->getId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
            ['sourceId' => $opportunity->getId(), 'sourceType' => 'opportunity'],
        ];

        try {
            $this->noteCreateService->createNote(
                'manual_attribution_requested',
                'collaborator',
                $collaborator->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
