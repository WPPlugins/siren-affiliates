<?php

namespace Siren\Notes\Core\Interfaces;

/**
 * Whether this site holds note records to read.
 *
 * A site reads its own notes, so the default says yes. A WordPress site that
 * reads its records from Siren Cloud has no notes, since Cloud serves none to
 * a site, and says no. A reader that only adds notes to a screen, such as the
 * reasons on a record chart, asks first and leaves them out, so it never makes
 * a read that is bound to fail and be logged.
 */
interface NoteRecordsAvailability
{
    public function served(): bool;
}
