<?php

namespace Siren\Properties\Service\Exceptions;

/**
 * A merge confirmation link that was genuine but ran out, for a store
 * record that still waits to merge. Siren sends the person a new link
 * rather than leave the record stuck.
 */
class ExpiredMergeTokenException extends InvalidMergeTokenException
{
    public function __construct(public readonly int $storeCollaboratorId)
    {
        parent::__construct('This link expired, so Siren emailed you a new one.');
    }
}
