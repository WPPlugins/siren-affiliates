<?php

namespace Siren\Engagements\Service\Services;

use Siren\Engagements\Core\Interfaces\PrunedEngagementArchive;

/**
 * The archive for a build with no analytics: pruned engagements simply go.
 */
class NoPrunedEngagementArchive implements PrunedEngagementArchive
{
    public function archive(array $engagementIds): void
    {
    }
}
