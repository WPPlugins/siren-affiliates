<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `tracking` section to a recipe preview by summarising
 * the attribution/tracking settings carried on the payload.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddTrackingToRecipePreview implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $tracking = $event->payload->getTracking();
        if ($tracking === []) {
            return;
        }

        $meta = [];
        foreach ($tracking as $key => $value) {
            $meta[] = (string) $key . ': ' . $this->scalarToString($value);
        }

        $event->addSection(new RecipePreviewSection(
            'tracking',
            'Tracking settings',
            1,
            [[
                'key' => 'tracking',
                'name' => 'Attribution & tracking',
                'meta' => $meta,
            ]],
        ));
    }

    protected function scalarToString(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        return '[' . gettype($value) . ']';
    }
}
