<?php

namespace Siren\Transactions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Events\RefundRecorded;
use Siren\Transactions\Core\Interfaces\TransactionRefundLock;
use Siren\Transactions\Engine\Core\Services\RefundLineRecorder;

/**
 * Writes a refund of the whole order on its transaction.
 *
 * Whatever the order has left becomes `refund` lines, so the transaction adds
 * up to nothing. The other listeners on {@see RefundTriggered} reject the
 * sale's conversions and rewards. A transaction that already adds up to
 * nothing, as after a redelivered refund, gets no more lines.
 *
 * @implements CanHandle<RefundTriggered>
 */
class RecordWholeRefundLines implements CanHandle
{
    public function __construct(
        protected RefundLineRecorder $recorder,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected TransactionRefundLock $lock
    ) {
    }

    /**
     * @param RefundTriggered $event
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();

        // A transaction a connected site only names by its order has no
        // lines here. Siren Cloud records them when the event arrives there.
        if ($transaction->getId() <= 0) {
            return;
        }

        $this->lock->run($transaction->getId(), function () use ($event, $transaction) {
            try {
                $recorded = $this->recorder->recordWhole($transaction, $event->getRefund());
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e, sprintf('The refund of transaction %d could not be recorded on its lines.', $transaction->getId()));

                return;
            }

            if ($recorded !== null) {
                $this->events->broadcast(new RefundRecorded($transaction, $recorded));
            }
        });
    }
}
