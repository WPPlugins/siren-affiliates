<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Obligations\Core\Events\ObligationIssued;

/**
 * Creates a note when an obligation is issued.
 *
 * Captures the obligation, the originating conversion (if present), and the collaborator
 * as note sources so the note appears in each entity's timeline.
 *
 * @see \Siren\Obligations\Core\Events\ObligationIssued
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForObligationIssued implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ObligationIssued event by creating a note with obligation, conversion, and collaborator sources.
     *
     * @param ObligationIssued $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $obligation = $event->getObligation();
        $conversionId = $event->getConversionId();

        $sources = [
            ['sourceId' => $obligation->getId(), 'sourceType' => 'obligation'],
            ['sourceId' => $obligation->getCollaboratorId(), 'sourceType' => 'collaborator'],
        ];

        if ($conversionId !== null) {
            $sources[] = ['sourceId' => $conversionId, 'sourceType' => 'conversion'];
        }

        try {
            $this->noteCreateService->createNote(
                'obligation_issued',
                'obligation',
                $obligation->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
