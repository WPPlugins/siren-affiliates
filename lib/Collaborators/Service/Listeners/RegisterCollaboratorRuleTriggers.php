<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\RuleTriggers\LeftRuleTrigger;
use Siren\RuleTriggers\Core\Events\RuleTriggerRegistryInitiated;

/**
 * Registers the rule triggers on the Collaborators module's own events:
 * "Left", on `CollaboratorLeft`. Every build loads this module, so every
 * build with the shared registry has it.
 *
 * @implements CanHandle<RuleTriggerRegistryInitiated>
 */
final class RegisterCollaboratorRuleTriggers implements CanHandle
{
    /**
     * The trigger holds no state, so a caller that builds this by hand gets a
     * fresh one.
     */
    public function __construct(protected LeftRuleTrigger $left = new LeftRuleTrigger())
    {
    }

    /**
     * @param Event $event The RuleTriggerRegistryInitiated event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof RuleTriggerRegistryInitiated) {
            $event->addTrigger($this->left);
        }
    }
}
