<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Obligations\Core\Events\ObligationCompleted;

/**
 * Creates a note when an obligation is completed.
 *
 * Captures the obligation, the payout that fulfilled it, and the collaborator
 * as note sources so the note appears in each entity's timeline.
 *
 * @see \Siren\Obligations\Core\Events\ObligationCompleted
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForObligationCompleted implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ObligationCompleted event by creating a note with obligation, payout, and collaborator sources.
     *
     * @param ObligationCompleted $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $obligation = $event->getObligation();
        $payoutId = $event->getPayoutId();

        $sources = [
            ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'],
            ['sourceId' => $payoutId, 'sourceType' => 'payout'],
            ['sourceId' => $obligation->getCollaboratorId(), 'sourceType' => 'collaborator'],
        ];

        try {
            $this->noteCreateService->createNote(
                'obligation_completed',
                'obligation',
                $obligation->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
