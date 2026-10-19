<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityTriggered implements Event
{
    protected Opportunity $opportunity;
    protected string $trigger;

    /**
     * @param Opportunity $opportunity
     * @param string $trigger
     */
    public function __construct(Opportunity $opportunity, string $trigger)
    {
        $this->opportunity = $opportunity;
        $this->trigger = $trigger;
    }

    public function getTrigger(): string
    {
        return $this->trigger;
    }

    /**
     * Gets the opportunity ID, if it exists.
     *
     * @return Opportunity
     */
    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public static function getId(): string
    {
        return 'opportunity_triggered';
    }
}
