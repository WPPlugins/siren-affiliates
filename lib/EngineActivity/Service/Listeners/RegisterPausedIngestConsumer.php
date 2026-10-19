<?php

namespace Siren\EngineActivity\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EngineActivity\Service\Services\PausedIngestConsumer;
use Siren\Queues\Core\Events\QueueConsumersRequested;

/**
 * Names the consumer of a paused org's event queue.
 *
 * @implements CanHandle<QueueConsumersRequested>
 */
class RegisterPausedIngestConsumer implements CanHandle
{
    /**
     * @param QueueConsumersRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addConsumer(PausedIngestConsumer::class);
    }
}
