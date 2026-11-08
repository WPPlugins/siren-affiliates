<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Listeners\RegisterSettingEditNoteBlueprints as Notes;
use Siren\Notes\Service\Support\SettingEditNoteWriter;
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Programs\Core\Events\ProgramSettingsChanged;
use Throwable;

/**
 * Writes a program's activity when a manager edits or deletes it.
 *
 * A save writes one note for each setting it changed, with the old and new
 * value, and names who saved. A save that changed nothing writes nothing.
 * A deletion writes one note that keeps the program's name, since the record
 * the note links to is gone. A name too long for a note ends in an ellipsis.
 *
 * Programs that a recipe or a migration writes never go through the route that
 * raises the edit event, so they write no notes. A permanent deletion raises
 * its event from the datastore, so it is noted whoever deleted the program:
 * a member, or the system when no member was acting.
 *
 * A failed note is logged and never undoes the save or the deletion. The
 * notes are written in a unit of work of their own, so on Siren Cloud a failed
 * note write cannot fail the transaction around the save.
 *
 * @implements CanHandle<ProgramSettingsChanged|ProgramDeleted>
 */
class CreateNotesForProgramEdits implements CanHandle
{
    public function __construct(
        protected SettingEditNoteWriter $writer,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        try {
            if ($event instanceof ProgramSettingsChanged && $event->programId > 0) {
                $this->writer->writeChanges(Notes::PROGRAM, $event->programId, $event->before, $event->after);
            }

            if ($event instanceof ProgramDeleted && $event->getProgramId() > 0) {
                $this->writer->writeDeleted(Notes::PROGRAM_DELETED, Notes::PROGRAM, $event->getProgramId(), 'programName', $event->getName());
            }
        } catch (Throwable $e) {
            $this->logger->error('Could not note the edit of a program: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
