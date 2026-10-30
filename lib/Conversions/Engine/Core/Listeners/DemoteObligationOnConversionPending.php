<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionPending;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/**
 * Demotes a conversion's obligation back to `draft` when the conversion is
 * moved off `complete` (approved) and back to `pending`.
 *
 * This is the exact inverse of {@see MarkObligationsAsApproved}, which promotes
 * the obligation `draft` → `approved` (payable) on {@see ConversionApproved}.
 * Without this cascade, un-approving a conversion left its obligation in the
 * `approved` state, and {@see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService}
 * selects obligations by `status = 'approved'` — so fulfillment generation would
 * pay out money for a conversion that is no longer approved.
 *
 * Only an `approved` obligation with no payout is demoted. Obligations already
 * `complete`, `rejected`, or `cancelled` are left alone: those are terminal or
 * in-flight states that a re-review of the conversion must not silently rewind.
 *
 * @implements CanHandle<ConversionPending>
 * @see \Siren\Conversions\Engine\Core\Listeners\MarkObligationsAsApproved
 * @see \Siren\Incentives\Engine\Core\Handlers\RejectObligations
 */
class DemoteObligationOnConversionPending implements CanHandle
{
    protected ConversionDatastore $conversions;
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;
    protected LoggerStrategy $logger;

    public function __construct(
        ConversionDatastore $conversions,
        ObligationDatastore $obligations,
        ObligationStatusBroadcaster $broadcaster,
        LoggerStrategy $loggerStrategy
    ) {
        $this->conversions = $conversions;
        $this->obligations = $obligations;
        $this->broadcaster = $broadcaster;
        $this->logger = $loggerStrategy;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        // Registered only for ConversionPending (see Conversions\Core\Initializer);
        // the CanHandle<ConversionPending> contract guarantees $event's type.
        try {
            /** @var \Siren\Conversions\Core\Models\Conversion $conversion */
            $conversion = $this->conversions->find($event->getConversionId());
            $obligationId = $conversion->getObligationId();

            if (!$obligationId) {
                // Conversion isn't bound to an obligation — nothing to demote.
                return;
            }

            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
            $previousStatus = $obligation->getStatus();

            // Only a payable (approved) obligation that is in no payout is rolled back to draft.
            if ($previousStatus !== ObligationStatuses::Approved || (int) $obligation->getPayoutId() !== 0) {
                return;
            }

            $this->obligations->update($obligationId, ['status' => 'draft']);

            // Broadcast so reporting aggregates re-bucket the obligation out of
            // the payable pool.
            $this->broadcaster->broadcastIfChanged($obligationId, 'draft', $previousStatus);
        } catch (RecordNotFoundException|DuplicateEntryException $e) {
            // Ignore
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
