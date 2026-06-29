<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `tracking` stanza to a recipe export by reading the
 * attribution/tracking configuration rows that Siren persists via the
 * shared Configs datastore.
 *
 * Lives in the Recipes domain because the mapping from the `tracking`
 * stanza to specific config keys (urlReference:key, config:minimumTrackingIdLength)
 * is a Recipes-format concern, not a Configs-domain concern.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddTrackingToRecipeExport implements CanHandle
{
    public function __construct(
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('tracking')) {
            return;
        }

        try {
            $out = [];
            $urlKey = $this->configs->getConfigValue('collaborator', 'urlReference', 'key');
            if (is_string($urlKey) && $urlKey !== '') {
                $out['urlKey'] = $urlKey;
            }
            $minimumIdLength = $this->configs->getConfigValue(
                'collaborators',
                'config',
                'minimumTrackingIdLength'
            );
            if (is_numeric($minimumIdLength)) {
                $out['minimumIdLength'] = (int) $minimumIdLength;
            }

            if ($event->sizesOnly) {
                $event->setSize('tracking', $out === [] ? 0 : 1);
                return;
            }

            if ($out !== []) {
                $event->addStanza('tracking', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }
}
