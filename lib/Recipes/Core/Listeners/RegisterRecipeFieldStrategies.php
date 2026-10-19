<?php

namespace Siren\Recipes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fields\Core\Strategies\MapStrategy;

/**
 * Declares JSON-output strategies for recipe export responses.
 *
 * `GET /recipes/export?sizes=1` answers with a `sizes` map of row counts keyed
 * by stanza, such as `programs => 3`. Field strategies apply by key name, and
 * `programs`, `collaborators` and `distributors` are declared collections
 * elsewhere, so the counts used to render as empty lists. Declaring `sizes` a
 * map stops the walk at that key and keeps the counts as numbers.
 *
 * @see \Siren\Recipes\Service\Rest\ExportRecipe
 * @implements CanHandle<FieldStrategyRegistryInitiated>
 */
class RegisterRecipeFieldStrategies implements CanHandle
{
    /**
     * @param FieldStrategyRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->add('sizes', MapStrategy::class);
    }
}
