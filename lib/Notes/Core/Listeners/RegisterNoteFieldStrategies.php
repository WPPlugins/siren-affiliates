<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\CollectionStrategy;
use Siren\Fields\Core\Strategies\MapStrategy;
use Siren\Fields\Core\Strategies\TemporalStrategy;

/**
 * Declares JSON-output strategies for Note response fields.
 *
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterNoteFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('dateCreated', TemporalStrategy::class);
        $event->add('editedDate', TemporalStrategy::class);

        $event->add('sources', CollectionStrategy::class);

        $event->add('links', CollectionStrategy::class);

        // `sourceData` is a free-form map used for template interpolation —
        // empty must serialize as `{}`, not `[]`, so the frontend Zod record
        // parse doesn't bail.
        $event->add('sourceData', MapStrategy::class);
    }
}
