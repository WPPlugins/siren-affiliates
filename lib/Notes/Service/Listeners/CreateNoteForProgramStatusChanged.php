<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Core\Support\StatusChange;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Programs\Core\Events\ProgramStatusChanged;

/**
 * Creates a note when a program's status is changed via a REST action.
 *
 * Listens to the domain event raised after a program status write succeeds.
 * The note keeps the status before and after, and the member who changed it.
 *
 * @see \Siren\Programs\Core\Events\ProgramStatusChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForProgramStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles a successful program status change.
     *
     * @param Event $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramStatusChanged) {
            return;
        }

        $change = new StatusChange($event->getNewStatus(), $event->getPreviousStatus());

        // A program already in that status has nothing to note.
        if (!$change->isChange()) {
            return;
        }

        $this->createNoteForProgram($event->getProgramId(), $change, $event->getActorId());
    }

    /**
     * Creates a note for a single program status change.
     *
     * @param int $programId The program that changed status.
     * @param StatusChange $change The status it moved from and to.
     * @param int|null $actorId The member who made the change, or null when no person did.
     * @return void
     */
    protected function createNoteForProgram(int $programId, StatusChange $change, ?int $actorId): void
    {
        $sources = [
            ['sourceId' => $programId, 'sourceType' => 'program'],
        ];

        try {
            $this->noteCreateService->createNote(
                'program_status_changed',
                'program',
                $programId,
                [...$sources, ...$this->member->sourcesForId($actorId)],
                $change->details() + $this->member->detailsForId($actorId)
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
