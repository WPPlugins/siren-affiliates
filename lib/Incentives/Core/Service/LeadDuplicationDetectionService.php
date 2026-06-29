<?php

namespace Siren\Incentives\Core\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Incentives\Core\Events\LeadDuplicationCheckRequested;

class LeadDuplicationDetectionService
{

    public function __construct(
        protected EventStrategy $event
    )
    {

    }

    /**
     * Check if this opportunity already has a lead conversion for this program within the expiration window.
     *
     * @param int $programId
     * @param int $opportunityId
     * @param int $currentEngagement
     * @return bool
     */
    public function hasDuplicateLead(int $programId, int $opportunityId, int $currentEngagement): bool
    {
        $event = new LeadDuplicationCheckRequested($programId, $opportunityId, $currentEngagement);
        $this->event->broadcast($event);

        return $event->getHasDuplicateLead();
    }

}