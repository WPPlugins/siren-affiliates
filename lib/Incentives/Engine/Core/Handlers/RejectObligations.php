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
 *  - Not yet in a payout (draft, approved): rejected.
 *  - `complete`, in a payout that has not been sent (unpaid or failed): taken
 *    out of that payout and rejected. No money has moved, so the refunded
 *    reward must not be paid.
 *  - `complete`, in a payout that is processing or paid: left as it is. The
 *    money is on its way or gone, and this does not claw it back.
 *  - `complete` with no payout: an admin marked it paid by hand, outside
 *    Siren. Left as it is, for the same reason.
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
        if (!$event instanceof ConversionRejected) {
            return;
        }

        try {
            $obligationId = $event->getConversion()->getObligationId();

            if ($obligationId === null) {
                return;
            }

            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);
            $previousStatus = $obligation->getStatus();

            if ($previousStatus === 'rejected') {
                return;
            }

            $attributes = ['status' => 'rejected'];

            // A reward in the retired `pending` status that a payout holds
            // is that payout's, as a complete one is.
            $inPayoutStatus = $previousStatus === 'complete'
                || ($previousStatus === 'pending' && (int) $obligation->getPayoutId() > 0);

            if ($inPayoutStatus) {
                // Complete with no payout is a reward an admin marked paid by
                // hand, outside Siren. That money has gone out: leave it.
                if ($this->unsentPayouts->payoutStateOf($obligation) === UnsentPayoutService::NO_PAYOUT) {
                    return;
                }

                // Otherwise complete means the obligation is in a payout. A
                // payout that was sent, or is being sent, keeps it: do not change it.
                if (!$this->unsentPayouts->release($obligation)) {
                    return;
                }

                // It is in no payout now. Clearing the link keeps the payout's
                // obligation list true, and lets the obligation be paid later
                // should an admin restore it.
                $attributes['payoutId'] = null;
            }

            $this->obligations->update($obligationId, $attributes);

            // Broadcast so reporting aggregates re-bucket the obligation. The
            // member who rejected the conversion rejected its reward too, so
            // the note names them. A refund carries no member and reads "the system".
            $this->broadcaster->broadcastIfChanged($obligationId, 'rejected', $previousStatus, $event->getActorId());
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
