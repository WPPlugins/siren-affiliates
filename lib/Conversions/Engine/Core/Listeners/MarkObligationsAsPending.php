<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/** @extends CanHandle<ConversionApproved> */
class MarkObligationsAsPending implements CanHandle
{
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;
    protected LoggerStrategy $logger;

    public function __construct(ObligationDatastore $obligations, ObligationStatusBroadcaster $broadcaster, LoggerStrategy $loggerStrategy)
    {
        $this->logger = $loggerStrategy;
        $this->broadcaster = $broadcaster;
        $this->obligations = $obligations;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if(!$event instanceof ConversionApproved){
            return;
        }

        $obligationId = $event->getConversion()->getObligationId();
        if (!$obligationId) {
            // Conversion isn't yet bound to an obligation — nothing to promote.
            return;
        }

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
            $previousStatus = $obligation->getStatus();

            if ($previousStatus === 'pending') {
                return;
            }

            $this->obligations->update($obligationId, ['status' => 'pending']);

            // Broadcast the transition so reporting (and any other
            // downstream listener) can react. Without this, internally
            // promoted obligations stay invisible to materialised
            // balances/earnings aggregates.
            $this->broadcaster->broadcastIfChanged($obligationId, 'pending', $previousStatus);
        } catch (RecordNotFoundException|DuplicateEntryException $e) {
            //Ignore
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
