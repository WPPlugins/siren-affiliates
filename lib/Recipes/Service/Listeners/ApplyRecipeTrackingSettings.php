<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that applies the recipe's tracking stanza to org-level config.
 *
 * The tracking stanza carries site-wide attribution settings that are
 * stored as generic config rows rather than fields on a domain model:
 * the referral URL parameter name (collaborator/urlReference/key) and
 * the minimum accepted tracking slug length (collaborators/config/
 * minimumTrackingIdLength). An omitted field leaves the target install's
 * existing value in place (upsert semantic).
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class ApplyRecipeTrackingSettings implements CanHandle
{
    public function __construct(
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('tracking')) {
            return;
        }

        $tracking = $event->getPayload()->getTracking();
        if ($tracking === []) {
            return;
        }

        try {
            $urlKey = $tracking['urlKey'] ?? null;
            if (is_string($urlKey) && $urlKey !== '') {
                $this->configs->setConfig('collaborator', 'urlReference', 'key', $urlKey);
            }

            $minimumIdLength = $tracking['minimumIdLength'] ?? null;
            if (is_int($minimumIdLength)) {
                $this->configs->setConfig(
                    'collaborators',
                    'config',
                    'minimumTrackingIdLength',
                    $minimumIdLength,
                );
            }

            $event->reportProgress('tracking', 1);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
