<?php

namespace Siren\Transactions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Events\RefundNotRecorded;
use Siren\Transactions\Core\Events\RefundRecorded;
use Siren\Transactions\Core\Interfaces\TransactionRefundLock;
use Siren\Transactions\Engine\Core\Services\RefundLineRecorder;

/**
 * Writes a refund of part of an order on its transaction.
 *
 * The refund becomes `refund` lines, and {@see RefundRecorded} sends the
 * sale's rewards to be worked out again. A refund that leaves the order worth
 * nothing reverses the whole sale instead: it is announced as recorded, then
 * as {@see RefundTriggered}, which rejects the sale's conversions and rewards
 * the way a refund of the whole order always has.
 *
 * Every integration's partial refund comes through here: Stripe and Shopify
 * webhooks, WooCommerce, a connected site's forwarded refund, the REST event
 * endpoint, and a refund kept because it arrived before its order and played
 * back once the order was recorded.
 *
 * @implements CanHandle<PartialRefundReceived>
 */
class RecordPartialRefundLines implements CanHandle
{
    public function __construct(
        protected RefundLineRecorder $recorder,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected TransactionRefundLock $lock
    ) {
    }

    /**
     * @param PartialRefundReceived $event
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();
        $refund = $event->getRefund();

        // A transaction a connected site only names by its order has no
        // lines here. Siren Cloud records the refund when the event arrives there.
        if ($transaction->getId() <= 0) {
            return;
        }

        // Recording the refund and replacing the rewards run as one, so two
        // deliveries at once cannot both replace the same rewards.
        $this->lock->run($transaction->getId(), fn() => $this->record($event));
    }

    protected function record(PartialRefundReceived $event): void
    {
        $transaction = $event->getTransaction();
        $refund = $event->getRefund();

        try {
            $recorded = $this->recorder->recordPartial($transaction, $refund);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('The refund of part of transaction %d could not be recorded.', $transaction->getId()));

            return;
        }

        if (is_string($recorded)) {
            $this->events->broadcast(new RefundNotRecorded($transaction, $refund, $recorded));

            return;
        }

        $this->events->broadcast(new RefundRecorded($transaction, $recorded));

        if ($recorded->isWhole()) {
            // Nothing is left of the order, so the sale is reversed as a
            // whole. Its lines already add up to nothing, so the whole
            // refund writes no more of them.
            $this->events->broadcast(new RefundTriggered($transaction, $refund->withKind($recorded->getKind())));
        }
    }
}
