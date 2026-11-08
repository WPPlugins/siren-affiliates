<?php

namespace Siren\Notes\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Notes\Rest\Service\GetNotePosition;
use Siren\Notes\Rest\Service\GetRecordChain;
use Siren\Notes\Rest\Service\GetNotesForSource;

/**
 * The Notes REST routes.
 */
final class Initializer implements HasControllers
{
    public function getControllers(): array
    {
        return [
            GetNotesForSource::class,
            GetNotePosition::class,
            GetNoteHistory::class,
            CreateNote::class,
            UpdateNote::class,
            DeleteNote::class,
            GetRecordChain::class,
        ];
    }
}
