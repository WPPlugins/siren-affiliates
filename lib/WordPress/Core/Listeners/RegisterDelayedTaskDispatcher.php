<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\WordPress\Core\Strategies\ActionSchedulerDelayedTaskStrategy;

/**
 * Registers the Action Scheduler action that dispatches a held task once its
 * wait is over.
 *
 * @implements CanHandle<\PHPNomad\Core\Events\Ready>
 */
class RegisterDelayedTaskDispatcher implements CanHandle
{
    public function __construct(protected ActionSchedulerDelayedTaskStrategy $strategy)
    {
    }

    public function handle(Event $event): void
    {
        $this->strategy->register();
    }
}
