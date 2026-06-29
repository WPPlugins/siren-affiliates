<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `commerce` section to a recipe preview by summarising
 * the currency/commerce settings carried on the payload.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddCommerceToRecipePreview implements CanHandle
{
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipePreviewRequested) {
            return;
        }

        $commerce = $event->payload->getCommerce();
        if ($commerce === []) {
            return;
        }

        $meta = [];
        foreach ($commerce as $key => $value) {
            $meta[] = (string) $key . ': ' . $this->scalarToString($value);
        }

        $event->addSection(new RecipePreviewSection(
            'commerce',
            'Commerce settings',
            1,
            [[
                'key' => 'commerce',
                'name' => 'Currency & checkout',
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
