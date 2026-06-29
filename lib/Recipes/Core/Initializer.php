<?php

namespace Siren\Recipes\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;

/**
 * Core initializer for the Recipes domain.
 *
 * Registers event-to-listener bindings for recipe processing.
 * Handlers that respond to RecipeApplyRequested are registered
 * in the Service layer initializer, not here.
 *
 * @see \Siren\Conversions\Core\Initializer
 */
class Initializer implements HasListeners
{
    /**
     * Returns the event-to-listener bindings for the Recipes core layer.
     *
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle>[]|class-string<\PHPNomad\Events\Interfaces\CanHandle>>
     */
    public function getListeners(): array
    {
        return [];
    }
}
