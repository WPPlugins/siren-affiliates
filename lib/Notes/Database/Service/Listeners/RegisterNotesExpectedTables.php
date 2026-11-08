<?php

namespace Siren\Notes\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Notes\Database\Service\Datastores\Note\NotesTable;
use Siren\Notes\Database\Service\Datastores\NoteVersion\NoteVersionsTable;

/**
 * Contributes Notes tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterNotesExpectedTables implements CanHandle
{
    public function __construct(
        protected NotesTable $notesTable,
        // The report lists the table itself, by its definition.
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected NoteVersionsTable $noteVersionsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->notesTable);
        $event->addTable($this->noteVersionsTable);
    }
}
