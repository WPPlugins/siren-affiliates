<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Brings a fulfillment's status in line with the payouts it holds.
 *
 * A fulfillment is complete when every payout in it is paid. Two things can
 * make that true: the last unpaid payout is paid, or the last unpaid payout
 * is taken out of the fulfillment because its only reward was refunded. Both
 * call here, so the rule lives in one place.
 *
 * Only an open fulfillment (pending or processing) is moved. A failed one
 * stays failed, and one already complete is left alone so the status event
 * fires once.
 *
 * @see \Siren\Fulfillments\Engine\Core\Listeners\CompleteFulfillmentWhenAllPayoutsPaid
 * @see \Siren\Fulfillments\Core\Services\UnsentPayoutService
 */
class FulfillmentSettlementService
{
    private const OPEN_STATUSES = ['pending', 'processing'];

    public function __construct(
        protected FulfillmentDatastore $fulfillments,
        protected PayoutDatastore $payouts,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Marks the fulfillment complete when it is open and all its payouts are
     * paid. A fulfillment with no payouts is left as it is.
     *
     * @param int|null $actorId The member whose action paid the last payout, when a person did.
     */
    public function completeIfAllPaid(int $fulfillmentId, ?int $actorId = null): void
    {
        try {
            $fulfillment = $this->fulfillments->find($fulfillmentId);

            if (!$fulfillment instanceof Fulfillment || !in_array($fulfillment->getStatus(), self::OPEN_STATUSES, true)) {
                return;
            }

            // Read the payouts fresh. A caller can hold a payout as it was
            // before its status changed.
            $payouts = $this->payoutsOf($fulfillmentId);

            if (empty($payouts)) {
                return;
            }

            foreach ($payouts as $payout) {
                if ($payout->getStatus() !== 'paid') {
                    return;
                }
            }

            $this->fulfillments->update($fulfillmentId, ['status' => 'complete']);
            $this->events->broadcast(new FulfillmentStatusChanged($fulfillment, 'complete', $fulfillment->getStatus(), $actorId));
        } catch (RecordNotFoundException $e) {
            // The fulfillment is gone. There is nothing to complete.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Whether the fulfillment is open and every one of its payouts is paid,
     * so {@see completeIfAllPaid()} would complete it.
     *
     * @throws DatastoreErrorException
     */
    public function isReadyToComplete(int $fulfillmentId): bool
    {
        try {
            $fulfillment = $this->fulfillments->find($fulfillmentId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        if (!$fulfillment instanceof Fulfillment || !in_array($fulfillment->getStatus(), self::OPEN_STATUSES, true)) {
            return false;
        }

        $payouts = $this->payoutsOf($fulfillmentId);

        if (empty($payouts)) {
            return false;
        }

        foreach ($payouts as $payout) {
            if ($payout->getStatus() !== 'paid') {
                return false;
            }
        }

        return true;
    }

    /**
     * Settles a fulfillment that just lost a payout. With no payout left it
     * is removed, because an empty batch would sit open forever: nothing in
     * it can be paid, and paying is what completes it. Otherwise it is
     * completed if what remains is all paid.
     */
    public function settleAfterPayoutRemoved(int $fulfillmentId): void
    {
        try {
            if (empty($this->payoutsOf($fulfillmentId))) {
                $this->fulfillments->delete($fulfillmentId);

                return;
            }
        } catch (RecordNotFoundException $e) {
            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        $this->completeIfAllPaid($fulfillmentId);
    }

    /**
     * @return Payout[]
     * @throws DatastoreErrorException
     */
    protected function payoutsOf(int $fulfillmentId): array
    {
        /** @var Payout[] $payouts */
        $payouts = $this->payouts->andWhere([
            ['column' => 'fulfillmentId', 'operator' => '=', 'value' => $fulfillmentId],
        ]);

        return $payouts;
    }
}
