<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Takes an obligation back out of a payout that has not been sent.
 *
 * Generating a fulfillment marks its obligations complete and adds their
 * values into a payout. Until that payout is sent no money has moved, so a
 * reward that is refunded in that window must not be paid. Left in place it
 * was: the refund rejected the conversion, the obligation stayed complete,
 * and the payout kept its full value.
 *
 * A payout counts as not sent while it is `unpaid` (waiting to be paid by
 * hand, by export, or by the worker) or `failed` (the provider refused it, so
 * nothing left the account, and a retry would send whatever value it holds).
 * A payout that is `processing` has a provider call in flight and one that is
 * `paid` is done. Those are left alone, and so is the obligation: money that
 * has gone out is not taken back here.
 *
 * @see \Siren\Incentives\Engine\Core\Handlers\RejectObligations
 */
class UnsentPayoutService
{
    /** Payout statuses in which no money has moved. */
    public const UNSENT_STATUSES = ['unpaid', 'failed'];

    public function __construct(
        protected PayoutDatastore $payouts,
        protected ObligationDatastore $obligations,
        protected FulfillmentSettlementService $settlement
    ) {
    }

    /**
     * Removes the obligation's value from its payout when that payout has not
     * been sent. The payout is deleted when the obligation was the only thing
     * in it, and its fulfillment is then settled.
     *
     * The payout's new value is the sum of the obligations that remain in it,
     * read fresh. It is not the old value minus this one, so a refund that is
     * delivered twice cannot subtract twice.
     *
     * This does not change the obligation. The caller rejects it and clears
     * its payout id.
     *
     * @return bool True when the obligation is in no payout that was or is
     *              being sent, so the caller may reject it. False when its
     *              payout is processing or paid and nothing was changed.
     * @throws DatastoreErrorException
     */
    public function release(Obligation $obligation): bool
    {
        $payoutId = (int) $obligation->getPayoutId();

        if ($payoutId === 0) {
            return true;
        }

        try {
            /** @var Payout $payout */
            $payout = $this->payouts->find($payoutId);
        } catch (RecordNotFoundException $e) {
            // The payout is gone. Nothing holds the obligation.
            return true;
        }

        if (!in_array($payout->getStatus(), self::UNSENT_STATUSES, true)) {
            return false;
        }

        /** @var Obligation[] $inPayout */
        $inPayout = $this->obligations->andWhere([
            ['column' => 'payoutId', 'operator' => '=', 'value' => $payoutId],
            ['column' => 'status', 'operator' => '=', 'value' => 'complete'],
        ]);

        $remaining = array_filter(
            $inPayout,
            fn (Obligation $other) => $other->getId() !== $obligation->getId()
        );

        if (empty($remaining)) {
            $this->payouts->delete($payoutId);
            $this->settlement->settleAfterPayoutRemoved($payout->getFulfillmentId());

            return true;
        }

        $this->payouts->update($payoutId, [
            'value' => array_sum(array_map(fn (Obligation $other) => $other->getValue(), $remaining)),
        ]);

        return true;
    }
}
