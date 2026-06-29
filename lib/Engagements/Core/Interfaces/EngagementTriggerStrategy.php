<?php
namespace Siren\Engagements\Core\Interfaces;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;

interface EngagementTriggerStrategy
{
    /**
     * @return string The name of this strategy.
     */
    public function getName(): string;

    /**
     * @return string A description of the strategy.
     */
    public function getDescription(): string;

    /**
     * @return class-string<Event>[] A list of events that this trigger should fire against.
     */
    public function getTriggeringEvents(): array;

    /**
     * Attempts to create or update engagements in the context of the specified event.
     *
     * Implementations should validate the event type, extract relevant data, and create or update engagement records as appropriate based on the strategy's triggering logic.
     *
     * @param Event $event The event that triggered this strategy.
     * @return Engagement[] Array of created or updated engagement instances, or an empty array if no engagements were created.
     */
    public function maybeCreateOrUpdateEngagements(Event $event): array;

    /**
     * Returns the unique identifier for this engagement trigger strategy type.
     *
     * @return string
     */
    public static function getId(): string;
}