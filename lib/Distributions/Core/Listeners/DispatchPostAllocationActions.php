<?php

namespace Siren\Distributions\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;

/**
 * Single choke point for post-allocation side effects on the distributor side.
 *
 * Listens to {@see AllocationCompleted}. Resolves the allocation's distributor through its
 * distribution, looks up the actions bound to that distributor, and dispatches each
 * registered strategy. Twin of
 * {@see \Siren\Programs\Core\Listeners\DispatchPostConversionActions} on the program side.
 *
 * Empty registry, empty junction, or any lookup failure = no-op. Errors per-strategy are
 * logged and swallowed.
 *
 * @implements CanHandle<AllocationCompleted>
 */
class DispatchPostAllocationActions implements CanHandle
{
    protected DistributorPostAllocationActionDatastore $bindings;
    protected DistributionDatastore $distributions;
    protected DistributorDatastore $distributors;
    protected PostAllocationActionStrategyProvider $provider;
    protected LoggerStrategy $logger;

    public function __construct(
        DistributorPostAllocationActionDatastore $bindings,
        DistributionDatastore $distributions,
        DistributorDatastore $distributors,
        PostAllocationActionStrategyProvider $provider,
        LoggerStrategy $logger
    ) {
        $this->bindings = $bindings;
        $this->distributions = $distributions;
        $this->distributors = $distributors;
        $this->provider = $provider;
        $this->logger = $logger;
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof AllocationCompleted) {
            return;
        }

        if (empty($this->provider->getKeys())) {
            return;
        }

        $allocation = $event->getAllocation();

        try {
            /** @var Distribution $distribution */
            $distribution = $this->distributions->find($allocation->getDistributionId());
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        try {
            /** @var Distributor $distributor */
            $distributor = $this->distributors->find($distribution->getDistributorId());
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        try {
            $actions = $this->bindings->getActionsForDistributor($distributor->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        foreach ($actions as $action) {
            $strategy = $this->provider->get($action->getActionType());

            if (!$strategy instanceof PostAllocationActionStrategy) {
                // Bound to a strategy that's not registered on this install; skip.
                continue;
            }

            try {
                $strategy->execute($allocation, $distributor);
            } catch (\Throwable $e) {
                // One action failing must not stop siblings; logException() takes \Exception
                // so wrap \Error et al. before passing.
                $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));
            }
        }
    }
}
