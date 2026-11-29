<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\DeletionBlocker;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;

/**
 * Permanently deletes a fulfillment without losing the money in it.
 *
 * A fulfillment is a batch of payouts. Deleting the batch row alone left its
 * payouts pointing at a fulfillment that no longer existed, and left their
 * obligations marked complete, so they could never be put into a new batch.
 *
 * Two rules apply now. A fulfillment that holds a paid payout, or one that is
 * being sent right now, cannot be deleted, because that payout is the record
 * that money left. Every other payout in the batch is undone with it: the
 * payout is removed and its obligations go back to approved, ready for the
 * next generation.
 *
 * A fulfillment must have status `failed` first. That is the soft-deleted
 * state the single DELETE route already writes, so both routes agree.
 */
class FulfillmentDeletionService
{
    /**
     * The status a fulfillment has once it is soft-deleted.
     */
    public const TRASHED = 'failed';

    /**
     * Payout statuses that mean money has left, or is leaving right now.
     */
    private const SETTLED_PAYOUT_STATUSES = ['paid', 'processing'];

    protected FulfillmentDatastore $fulfillments;
    protected PayoutDatastore $payouts;
    protected ObligationDatastore $obligations;
    protected ObligationStatusBroadcaster $broadcaster;

    public function __construct(
        FulfillmentDatastore $fulfillments,
        PayoutDatastore $payouts,
        ObligationDatastore $obligations,
        ObligationStatusBroadcaster $broadcaster
    ) {
        $this->fulfillments = $fulfillments;
        $this->payouts = $payouts;
        $this->obligations = $obligations;
        $this->broadcaster = $broadcaster;
    }

    /**
     * Throws when the fulfillment may not be permanently deleted.
     *
     * @throws DeletionBlockedException When it is not soft-deleted yet, or holds a paid payout.
     * @throws RecordNotFoundException When the fulfillment does not exist.
     * @throws DatastoreErrorException
     */
    public function assertDeletable(int $fulfillmentId): void
    {
        /** @var Fulfillment $fulfillment */
        $fulfillment = $this->fulfillments->find($fulfillmentId);

        if ($fulfillment->getStatus() !== self::TRASHED) {
            throw new DeletionBlockedException(\esc_html(sprintf(
                'Fulfillment #%d cannot be permanently deleted while its status is "%s". Mark it failed first.',
                $fulfillmentId,
                $fulfillment->getStatus()
            )));
        }

        $settled = count(array_filter(
            $this->getPayouts($fulfillmentId),
            fn(Payout $payout) => in_array($payout->getStatus(), self::SETTLED_PAYOUT_STATUSES, true)
        ));

        if ($settled > 0) {
            $blocker = new DeletionBlocker('paidPayouts', $settled, 'payout that was paid or is being sent', 'payouts that were paid or are being sent');

            throw new DeletionBlockedException(\esc_html(sprintf(
                'Fulfillment #%d cannot be permanently deleted because it holds %s. It is the record that the money was sent.',
                $fulfillmentId,
                $blocker->describe()
            )), [$blocker]); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * Deletes the fulfillment, undoing every payout in it that was not paid.
     *
     * @throws DeletionBlockedException When the fulfillment may not be deleted.
     * @throws RecordNotFoundException When the fulfillment does not exist.
     * @throws DatastoreErrorException
     */
    public function delete(int $fulfillmentId): void
    {
        $this->assertDeletable($fulfillmentId);

        foreach ($this->getPayouts($fulfillmentId) as $payout) {
            $this->releaseObligations($payout->getId());
            $this->payouts->delete($payout->getId());
        }

        $this->fulfillments->delete($fulfillmentId);
    }

    /**
     * Puts the obligations of an undone payout back to approved, so the next
     * generation picks them up again.
     *
     * @throws DatastoreErrorException
     */
    protected function releaseObligations(int $payoutId): void
    {
        try {
            /** @var Obligation[] $obligations */
            $obligations = $this->obligations->andWhere([
                ['column' => 'payoutId', 'operator' => '=', 'value' => $payoutId],
            ]);
        } catch (RecordNotFoundException $e) {
            return;
        }

        foreach ($obligations as $obligation) {
            $this->obligations->update($obligation->getId(), [
                'payoutId' => null,
                'status' => ObligationStatuses::Approved,
            ]);
            // Only the REST delete and the bulk delete reach this, so a person asked for it.
            $this->broadcaster->broadcastIfChangedByMember($obligation->getId(), ObligationStatuses::Approved, $obligation->getStatus());
        }
    }

    /**
     * @return Payout[]
     * @throws DatastoreErrorException
     */
    protected function getPayouts(int $fulfillmentId): array
    {
        try {
            /** @var Payout[] $payouts */
            $payouts = $this->payouts->andWhere([
                ['column' => 'fulfillmentId', 'operator' => '=', 'value' => $fulfillmentId],
            ]);

            return $payouts;
        } catch (RecordNotFoundException $e) {
            return [];
        }
    }
}
