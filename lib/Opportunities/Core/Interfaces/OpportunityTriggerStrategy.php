<?php

namespace Siren\Opportunities\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

interface OpportunityTriggerStrategy
{
    /**
     * @return class-string<Event>[] A list of events that this trigger should fire against.
     */
    public function getTriggeringEvents(): array;

    /**
     * Attempts to create an opportunity in the context of the specified event.
     *
     * @param Event $event
     * @return Opportunity|null
     */
    public function maybeCreateOrUpdateOpportunity(Event $event): ?Opportunity;

    /**
     * Returns the unique identifier for this opportunity trigger strategy type.
     *
     * @return string The unique identifier for this trigger strategy.
     */
    public static function getId(): string;
}