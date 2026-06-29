<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `commerce` stanza to a recipe export by reading the
 * currency/commerce configuration rows Siren persists via the shared
 * Configs datastore.
 *
 * Lives in the Recipes domain because the mapping from the `commerce`
 * stanza to specific config keys (commerce:currencyCode:default) is a
 * Recipes-format concern, not a Configs-domain concern.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddCommerceToRecipeExport implements CanHandle
{
    public function __construct(
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('commerce')) {
            return;
        }

        try {
            $out = [];
            $defaultCurrency = $this->configs->getConfigValue('commerce', 'currencyCode', 'default');
            if (is_string($defaultCurrency) && $defaultCurrency !== '') {
                $out['defaultCurrency'] = $defaultCurrency;
            }

            if ($event->sizesOnly) {
                $event->setSize('commerce', $out === [] ? 0 : 1);
                return;
            }

            if ($out !== []) {
                $event->addStanza('commerce', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }
}
