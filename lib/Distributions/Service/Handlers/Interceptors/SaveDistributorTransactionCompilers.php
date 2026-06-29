<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Distributions\Service\Traits\WithDistributorEventValidations;

/**
 * Saves transaction compilers when a distributor is created or updated via REST API.
 *
 * Transaction compilers determine which parts of a transaction are included
 * when calculating distribution amounts (line items, discounts, fees, shipping, taxes).
 *
 * Note: The DistributionTransactionCompilerDatastore uses 'distributionId' column
 * to store the distributor ID (confusing naming from WordPress admin legacy).
 *
 * @extends CanHandle<DistributorActionEvent>
 */
class SaveDistributorTransactionCompilers implements CanHandle
{
    use WithDistributorEventValidations;

    protected DistributionTransactionCompilerDatastore $datastore;
    protected LoggerStrategy $logger;

    public function __construct(DistributionTransactionCompilerDatastore $datastore, LoggerStrategy $logger)
    {
        $this->logger = $logger;
        $this->datastore = $datastore;
    }

    /**
     * Handle saving transaction compilers for a distributor.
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

        $transactionCompilers = $event->getRequest()->getParam('transactionCompilers');

        // transactionCompilers is optional - if not provided, skip
        if ($transactionCompilers === null) {
            return;
        }

        // Ensure it's an array
        if (!is_array($transactionCompilers)) {
            return;
        }

        $distributorId = $event->getDistributorId();

        try {
            // Delete existing compilers for this distributor
            // Note: distributionId column stores the distributor ID
            $this->datastore->deleteWhere([
                ['column' => 'distributionId', 'operator' => '=', 'value' => $distributorId]
            ]);

            // Create new compilers
            foreach ($transactionCompilers as $compiler) {
                // Skip invalid values
                if (!is_string($compiler) || empty($compiler)) {
                    continue;
                }

                $this->datastore->create([
                    'distributionId' => $distributorId,
                    'transactionCompiler' => $compiler,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving transaction compilers");
        }
    }
}
