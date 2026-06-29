<?php

namespace Siren\ProgramGroups\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;

/**
 * Declares JSON-output strategies for ProgramGroup response fields.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterProgramGroupFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('programIds', CollectionStrategy::class);
        $event->add('programs', CollectionStrategy::class);
    }
}
