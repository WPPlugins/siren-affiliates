<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note per renewed conversion when a renewal awards conversions.
 *
 * Iterates each conversion and records it with conversion, transaction, program,
 * and collaborator (resolved from each engagement) sources.
 *
 * @see \Siren\Conversions\Core\Events\RenewedConversionsAwarded
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForRenewedConversionsAwarded implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RenewedConversionsAwarded $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $program = $event->getProgram();
        $transaction = $event->getTransaction();

        $collaboratorIds = [];
        foreach ($event->getEngagements() as $engagement) {
            $collaboratorIds[$engagement->getCollaboratorId()] = true;
        }

        foreach ($event->getConversions() as $conversion) {
            $sources = [
                ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'],
                ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
                ['sourceId' => $program->getId(), 'sourceType' => 'program'],
            ];

            foreach (array_keys($collaboratorIds) as $collaboratorId) {
                $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
            }

            try {
                $this->noteCreateService->createNote(
                    'renewed_conversions_awarded',
                    'conversion',
                    $conversion->getId(),
                    $sources
                );
            } catch (Throwable $e) {
                $this->logger->error($e->getMessage(), ['exception' => $e]);
            }
        }
    }
}
