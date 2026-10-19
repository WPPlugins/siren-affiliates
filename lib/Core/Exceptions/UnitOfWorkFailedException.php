<?php

namespace Siren\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Thrown when a unit of work was undone because a write inside it failed.
 *
 * It extends DatastoreErrorException so that code written before units of
 * work existed, which catches that type and answers with an error, keeps
 * answering with an error. The first failure is available as the previous
 * exception.
 *
 * @see \Siren\Core\Interfaces\UnitOfWork
 */
class UnitOfWorkFailedException extends DatastoreErrorException
{
    public function __construct(?\Throwable $reason = null)
    {
        $detail = $reason === null
            ? ''
            : ' First failure: ' . rtrim($reason->getMessage() !== '' ? $reason->getMessage() : get_class($reason), '.') . '.';

        parent::__construct('A write failed, so every write in the same unit of work was undone.' . $detail, 500, $reason);
    }
}
