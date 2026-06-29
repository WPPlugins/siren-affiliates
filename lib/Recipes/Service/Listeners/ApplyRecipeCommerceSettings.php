<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that applies the recipe's commerce stanza to org-level config.
 *
 * Today this only carries the default currency identifier
 * (commerce/currencyCode/default), but the stanza is sized for future
 * commerce-wide settings (tax handling, minimum conversion amount, etc.)
 * to land here without scattering site-level config into new domains.
 * An omitted field leaves the target install's existing value in place.
 *
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class ApplyRecipeCommerceSettings implements CanHandle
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

        if (!$event->isInBatch('commerce')) {
            return;
        }

        $commerce = $event->getPayload()->getCommerce();
        if ($commerce === []) {
            return;
        }

        try {
            $defaultCurrency = $commerce['defaultCurrency'] ?? null;
            if (is_string($defaultCurrency) && $defaultCurrency !== '') {
                $this->configs->setConfig(
                    'commerce',
                    'currencyCode',
                    'default',
                    $defaultCurrency,
                );
            }

            $event->reportProgress('commerce', 1);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
