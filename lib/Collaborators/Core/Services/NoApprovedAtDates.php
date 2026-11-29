<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Collaborators\Core\Interfaces\ApprovedAtDates;

/**
 * The dates for an edition that keeps none: no one carries one. Plus and up,
 * and Siren Cloud, bind the condition set module's.
 */
final class NoApprovedAtDates implements ApprovedAtDates
{
    public function approvedOf(array $collaboratorIds): array
    {
        return [];
    }
}
