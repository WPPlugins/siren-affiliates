<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Reads whether a program still holds its `notYetLive` mark, for Programs
 * code below the service layer. ProgramDatastore reads it before a permanent
 * delete, so ProgramDeleted can say whether the program ever went live
 * before RemoveDeletedProgramSettings removes the mark with the program's
 * other rows.
 *
 * Implemented by \Siren\Programs\Service\Services\ProgramGoLiveRecord.
 */
interface ProgramNotYetLiveMark
{
    /**
     * @throws DatastoreErrorException When the mark can't be read. Never answered as unmarked.
     */
    public function isMarkedNotYetLive(int $programId): bool;
}
