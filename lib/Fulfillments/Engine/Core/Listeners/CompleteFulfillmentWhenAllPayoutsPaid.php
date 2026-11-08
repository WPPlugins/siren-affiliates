<?php

namespace Siren\Fulfillments\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Core\Services\FulfillmentSettlementService;

/**
 * Marks a fulfillment complete once every payout in it is paid.
 *
 * A fulfillment is complete when all of its payouts have been disbursed. Paying
 * the last payout is what makes that true, whether it was paid by a bulk
 * "mark paid", a CSV export, or an automatic disbursement. All three broadcast
 * {@see PayoutPaid}, so the transition lives here and not in any one of them.
 *
 * The rule itself is in {@see FulfillmentSettlementService}, which a refund
 * that empties a payout also calls.
 *
 * @implements CanHandle<PayoutPaid>
 */
class CompleteFulfillmentWhenAllPayoutsPaid implements CanHandle
{
    public function __construct(
        protected FulfillmentSettlementService $settlement
    ) {
    }

    /**
     * @param PayoutPaid $event
     */
    public function handle(Event $event): void
    {
        $this->settlement->completeIfAllPaid($event->getPayout()->getFulfillmentId(), $event->getActorId());
    }
}
