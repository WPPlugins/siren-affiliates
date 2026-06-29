<?php

namespace Siren\Incentives\Core\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/** @extends CanHandle<ConversionRejected> */
class RejectObligations implements CanHandle
{
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;
    protected LoggerStrategy $logger;
    protected PayoutDatastore $payouts;

    public function __construct(ObligationDatastore $obligations, PayoutDatastore $payouts, ObligationStatusBroadcaster $broadcaster, LoggerStrategy $logger)
    {
        $this->payouts = $payouts;
        $this->logger = $logger;
        $this->broadcaster = $broadcaster;
        $this->obligations = $obligations;
    }

    public function handle(Event $event): void
    {
        try {
            $obligationId = $event->getConversion()->getObligationId();

            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
            $previousStatus = $obligation->getStatus();

            // Do not change completed obligations.
            if ($previousStatus === 'complete' || $previousStatus === 'rejected') {
                return;
            }

            $this->obligations->update($obligationId, [
                'status' => 'rejected'
            ]);

            // Broadcast so reporting aggregates re-bucket the obligation.
            $this->broadcaster->broadcastIfChanged($obligationId, 'rejected', $previousStatus);
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
