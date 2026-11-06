<?php

namespace Siren\Reporting\Core\Interfaces;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Reporting\Core\Models\WatchedConnection;

/**
 * Lists one kind of the current organization's connections, each with when
 * it last had activity. It only reads what is already recorded, since the
 * scan asks every hour.
 */
interface ConnectionSource
{
    /**
     * @return list<WatchedConnection>
     * @throws DatastoreErrorException
     */
    public function connections(DateTimeImmutable $now): array;
}
