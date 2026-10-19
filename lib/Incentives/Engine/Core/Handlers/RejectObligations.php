<?php

namespace Siren\Incentives\Engine\Core\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Fulfillments\Core\Services\UnsentPayoutService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/**
 * Rejects the obligation of a conversion that was rejected, which is what a
 * refund does to every conversion on its transaction.
 *
 * What happens depends on how far the reward has travelled:
 *
 *  - Not yet in a payout (draft, pending, approved): rejected.
 *  - `complete`, in a payout that has not been sent (unpaid or failed): taken
 *    out of that payout and rejected. No money has moved, so the refunded
 *    reward must not be paid.
 *  - `complete`, in a payout that is processing or paid: left as it is. The
 *    money is on its way or gone, and this does not claw it back.
 *
 * @extends CanHandle<ConversionRejected>
 * @see UnsentPayoutService
 */
class RejectObligations implements CanHandle
{
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;
    protected LoggerStrategy $logger;
    protected UnsentPayoutService $unsentPayouts;

    public function __construct(ObligationDatastore $obligations, UnsentPayoutService $unsentPayouts, ObligationStatusBroadcaster $broadcaster, LoggerStrategy $logger)
    {
        $this->unsentPayouts = $unsentPayouts;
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

            if ($previousStatus === 'rejected') {
                return;
            }

            $attributes = ['status' => 'rejected'];

            if ($previousStatus === 'complete') {
                // Complete means the obligation is in a payout. A payout that
                // was sent, or is being sent, keeps it: do not change it.
                if (!$this->unsentPayouts->release($obligation)) {
                    return;
                }

                // It is in no payout now. Clearing the link keeps the payout's
                // obligation list true, and lets the obligation be paid later
                // should an admin restore it.
                $attributes['payoutId'] = null;
            }

            $this->obligations->update($obligationId, $attributes);

            // Broadcast so reporting aggregates re-bucket the obligation.
            $this->broadcaster->broadcastIfChanged($obligationId, 'rejected', $previousStatus);
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
