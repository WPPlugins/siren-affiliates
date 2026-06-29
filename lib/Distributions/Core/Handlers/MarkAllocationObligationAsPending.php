<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/**
 * @extends CanHandle<AllocationCompleted>
 */
class MarkAllocationObligationAsPending implements CanHandle
{
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;
    protected LoggerStrategy $logger;

    public function __construct(ObligationDatastore $obligations, ObligationStatusBroadcaster $broadcaster, LoggerStrategy $logger)
    {
        $this->obligations = $obligations;
        $this->broadcaster = $broadcaster;
        $this->logger = $logger;
    }

    public function handle(Event $event): void
    {
        $allocation = $event->getAllocation();
        $obligationId = $allocation->getObligationId();

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
            $previousStatus = $obligation->getStatus();

            if ($previousStatus === 'pending') {
                return;
            }

            $this->obligations->update($obligationId, [
                'status' => 'pending'
            ]);

            // Broadcast so reporting aggregates can re-bucket the obligation.
            $this->broadcaster->broadcastIfChanged($obligationId, 'pending', $previousStatus);
        } catch (RecordNotFoundException $e) {
            // Allocation pointed at a missing obligation — nothing to do.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
