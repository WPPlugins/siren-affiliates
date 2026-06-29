<?php

namespace Siren\Collaborators\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;
use Siren\Fields\Core\Strategies\TemporalStrategy;

/**
 * Declares JSON-output strategies for Collaborator response fields.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterCollaboratorFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('createdDate', TemporalStrategy::class);
        $event->add('modifiedDate', TemporalStrategy::class);

        $event->add('programs', CollectionStrategy::class);
        $event->add('aliases', CollectionStrategy::class);
        $event->add('distributors', CollectionStrategy::class);
    }
}
