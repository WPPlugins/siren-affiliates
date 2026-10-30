<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * A trigger, such as a page view or a lead, landed on an opportunity.
 *
 * It fires for every trigger, whether it created the opportunity or found
 * one that existed. {@see wasCreated()} tells the two apart.
 */
class OpportunityTriggered implements Event
{
    protected Opportunity $opportunity;
    protected string $trigger;
    protected readonly bool $created;

    /**
     * @param Opportunity $opportunity
     * @param string $trigger
     * @param bool $created Whether this trigger created the opportunity.
     */
    public function __construct(Opportunity $opportunity, string $trigger, bool $created = false)
    {
        $this->opportunity = $opportunity;
        $this->trigger = $trigger;
        $this->created = $created;
    }

    /**
     * Whether this trigger created the opportunity, rather than landing on
     * one that existed.
     */
    public function wasCreated(): bool
    {
        return $this->created;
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
