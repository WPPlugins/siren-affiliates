<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Listeners\RegisterSetupNoteBlueprints;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Throwable;

/**
 * Notes a program created by hand: who created it, in the program's own
 * activity and in the activity of the member who did it.
 *
 * A program a recipe creates is noted when the import finishes, naming the
 * recipe ({@see \Siren\Recipes\Service\Listeners\CreateNotesForAppliedRecipe}).
 * A failed note is logged and never undoes the program.
 *
 * @implements CanHandle<Event>
 */
class CreateNoteForProgramCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ProgramActionEvent || $event->getAction() !== ActionTypes::Create) {
            return;
        }

        if ($event->getResponse()->getStatus() >= 300) {
            return;
        }

        $programId = $event->getProgramId();

        if ($programId <= 0) {
            return;
        }

        try {
            $this->notes->createNote(
                RegisterSetupNoteBlueprints::PROGRAM_CREATED,
                'program',
                $programId,
                [['sourceId' => $programId, 'sourceType' => 'program'], ...$this->member->sources()],
                $this->member->details()
            );
        } catch (Throwable $e) {
            $this->logger->error('Could not note the creation of program ' . $programId . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
