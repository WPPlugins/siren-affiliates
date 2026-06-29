<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Distributions\Service\Traits\WithDistributorEventValidations;

/**
 * Saves revenue percentage when a distributor is created or updated via REST API.
 *
 * Stored per-distributor under the config key
 * ('distributor', 'poolResolver', (string) $distributorId). Parallel writes
 * for different distributors no longer clobber each other.
 *
 * @extends CanHandle<DistributorActionEvent>
 */
class SaveDistributorRevenuePercentage implements CanHandle
{
    use WithDistributorEventValidations;

    protected ConfigDatastore $configDatastore;
    protected LoggerStrategy $logger;

    public function __construct(ConfigDatastore $configDatastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->configDatastore = $configDatastore;
    }

    /**
     * Handle saving revenue percentage for a distributor.
     *
     * @param DistributorActionEvent $event
     * @return void
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        $revenuePercentage = $event->getRequest()->getParam('revenuePercentage');

        // revenuePercentage is optional - if not provided, skip
        if ($revenuePercentage === null) {
            return;
        }

        // Must be a valid number
        if (!is_numeric($revenuePercentage)) {
            return;
        }

        $distributorId = $event->getDistributorId();
        if ($distributorId === null) {
            return;
        }

        try {
            $this->configDatastore->setConfig(
                'distributor',
                'poolResolver',
                (string) $distributorId,
                (int) $revenuePercentage
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving revenue percentage");
        }
    }
}
