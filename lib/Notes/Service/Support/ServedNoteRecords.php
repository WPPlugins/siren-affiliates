<?php

namespace Siren\Notes\Service\Support;

use Siren\Notes\Core\Interfaces\NoteRecordsAvailability;

/**
 * The site holds its own note records.
 */
class ServedNoteRecords implements NoteRecordsAvailability
{
    public function served(): bool
    {
        return true;
    }
}
