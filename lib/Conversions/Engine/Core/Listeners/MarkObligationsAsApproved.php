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
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/**
 * Makes a conversion's obligation payable when the conversion is approved, by
 * moving it from `draft` to `approved`, the status fulfillment generation
 * pays.
 *
 * Only a `draft` obligation is approved. That is the status an obligation
 * holds while its conversion waits for approval. Any other status means the
 * obligation has moved on: it is approved already, in a payout that is being
 * sent or was paid, or it was rejected or deleted. A conversion can be
 * approved again after it was moved back to pending, and approving it must
 * not put an obligation that was paid back among the payable ones.
 *
 * @extends CanHandle<ConversionApproved>
 * @see \Siren\Conversions\Engine\Core\Listeners\DemoteObligationOnConversionPending
 */
class MarkObligationsAsApproved implements CanHandle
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

            // Only an obligation still waiting for its conversion's approval is approved.
            if ($previousStatus !== ObligationStatuses::Draft) {
                return;
            }

            $this->obligations->update($obligationId, ['status' => ObligationStatuses::Approved]);

            // Broadcast the transition so reporting (and any other
            // downstream listener) can react. Without this, internally
            // promoted obligations stay invisible to materialised
            // balances/earnings aggregates. The member who approved the
            // conversion approved its reward too, so the note names them. An
            // automatic approval carries no member and reads "the system".
            $this->broadcaster->broadcastIfChanged($obligationId, ObligationStatuses::Approved, $previousStatus, $event->getActorId());
        } catch (RecordNotFoundException|DuplicateEntryException $e) {
            //Ignore
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
