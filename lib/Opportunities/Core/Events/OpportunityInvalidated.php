<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

class OpportunityInvalidated implements Event
{
    protected Opportunity $opportunity;

    public function __construct(Opportunity $opportunity)
    {
        $this->opportunity = $opportunity;
    }

    /**
     * @return Opportunity
     */
    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public static function getId(): string
    {
        return 'opportunity_invalidated';
    }
}