<?php

namespace Siren\Collaborators\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Throwable;

/**
 * A kind of place wrote some of a list's rows and then failed. It names the
 * collaborators whose rows went in before the failure. The ledger ends the
 * holds it opened for everyone else in the list and lets this propagate, so
 * a caller can tell who was written and who was not.
 */
class MembershipWriteInterrupted extends DatastoreErrorException
{
    /**
     * @param list<int> $written The collaborators whose rows this call wrote before it failed, in the order given.
     */
    public function __construct(public readonly array $written, Throwable $previous)
    {
        parent::__construct('A membership write stopped partway: ' . $previous->getMessage(), 0, $previous);
    }
}
