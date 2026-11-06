<?php

namespace Siren\Reporting\Core\Interfaces;

use DateTimeImmutable;
use Siren\Reporting\Core\Models\ProbeFinding;
use Siren\Reporting\Core\Models\WatchedConnection;

/**
 * Checks an idle connection for a fault.
 *
 * Only a connection idle for more than a day is probed, at most once a day.
 * A probe that cannot check this kind of connection, or cannot tell this
 * time, answers null. A probe never contacts the merchant.
 */
interface ConnectionProbe
{
    public function probe(WatchedConnection $connection, DateTimeImmutable $now): ?ProbeFinding;
}
