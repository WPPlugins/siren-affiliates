<?php

namespace Siren\Collaborators\Service\Services;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Collaborators\Core\Interfaces\CollaboratorMoneyClock;

/**
 * The real clock, in UTC. Bound in {@see \Siren\Collaborators\Service\Initializer}.
 */
class SystemCollaboratorMoneyClock implements CollaboratorMoneyClock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
