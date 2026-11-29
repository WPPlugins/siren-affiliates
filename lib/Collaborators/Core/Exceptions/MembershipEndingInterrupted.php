<?php

namespace Siren\Collaborators\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Throwable;

/**
 * A release failed after the membership row was gone: in the read after its
 * own delete, or while it put the row back, in that call or for an earlier
 * attempt's delete. The hold is ended and not finished, so the membership
 * was ended and what follows it was not. The time limit run words its log
 * by this, and records the previous throwable's class as the hold's error.
 * A failure while the row is still there propagates as it is.
 */
class MembershipEndingInterrupted extends DatastoreErrorException
{
    public function __construct(Throwable $previous)
    {
        parent::__construct('A membership was ended and its ending stopped partway: ' . $previous->getMessage(), 0, $previous);
    }
}
