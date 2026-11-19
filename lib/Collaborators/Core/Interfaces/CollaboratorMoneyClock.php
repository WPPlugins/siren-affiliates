<?php

namespace Siren\Collaborators\Core\Interfaces;

use DateTimeImmutable;

/**
 * The time a collaborator's "this month" is counted from. A seam so tests can
 * pin the month instead of racing the real clock across a month's end.
 */
interface CollaboratorMoneyClock
{
    /** Now, in UTC. */
    public function now(): DateTimeImmutable;
}
