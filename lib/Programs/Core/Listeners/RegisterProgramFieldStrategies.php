<?php

namespace Siren\Programs\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;
use Siren\Fields\Core\Strategies\MapStrategy;
use Siren\Fields\Core\Strategies\TemporalStrategy;

/**
 * Declares JSON-output strategies for Program response fields. Registered
 * against {@see FieldStrategyRegistryInitiated} so the declarations only load
 * when the strategy registry is actually touched.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterProgramFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        // Dates emit ISO 8601, pass pre-formatted strings through, preserve null.
        $event->add('createdDate', TemporalStrategy::class);
        $event->add('modifiedDate', TemporalStrategy::class);

        // Collections coerce to sequential JSON arrays even when the
        // underlying PHP array picks up non-zero-indexed keys.
        $event->add('collaborators', CollectionStrategy::class);
        $event->add('engagementTypes', CollectionStrategy::class);
        $event->add('transactionCompilers', CollectionStrategy::class);

        // Map — empty value serializes as `{}`, not `[]`.
        $event->add('incentiveCalculation', MapStrategy::class);
    }
}
