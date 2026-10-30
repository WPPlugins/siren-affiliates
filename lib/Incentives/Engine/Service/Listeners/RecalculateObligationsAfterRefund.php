<?php

namespace Siren\Incentives\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Incentives\Engine\Core\Services\ObligationRecalculationService;
use DateTimeImmutable;
use Siren\Obligations\Core\Enums\ObligationSupersessionReasons;
use Siren\Transactions\Core\Events\RefundNotRecorded;
use Siren\Transactions\Core\Events\RefundRecorded;
use Siren\Obligations\Core\Models\TransactionChange;

/**
 * Works a sale's rewards out again once a refund of part of it is on its
 * transaction.
 *
 * A refund that left the order worth nothing is left to
 * {@see \Siren\Commerce\Events\RefundTriggered}, which rejects every reward
 * that was not paid and replaces none.
 *
 * @implements CanHandle<RefundRecorded|RefundNotRecorded>
 * @see ObligationRecalculationService
 */
class RecalculateObligationsAfterRefund implements CanHandle
{
    public function __construct(
        protected ObligationRecalculationService $recalculation,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RefundRecorded|RefundNotRecorded $event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof RefundNotRecorded) {
            $this->retry($event);

            return;
        }

        if ($event->isWhole()) {
            return;
        }

        try {
            $this->recalculation->recalculate($event->getTransaction(), TransactionChange::fromRefund($event->getRefund()));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('The rewards of transaction %d could not be worked out again after its refund.', $event->getTransaction()->getId()));
        }
    }

    /**
     * A refund delivered again is already on the transaction. The work that
     * followed it may have failed the first time. When no reward was rejected
     * for that refund yet, it runs again, quietly when it changes nothing.
     */
    protected function retry(RefundNotRecorded $event): void
    {
        $reference = $event->getRefund()->getReference();

        // Only a refund Siren can name can tell whether its work ran. One
        // with no id, such as a Stripe running total, is not retried.
        if ($event->getReason() !== RefundNotRecorded::ALREADY_RECORDED || $reference === null) {
            return;
        }

        try {
            if ($this->recalculation->wasApplied($event->getTransaction(), $reference)) {
                return;
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        $change = new TransactionChange(
            ObligationSupersessionReasons::Refund,
            $event->getRefund()->getReference(),
            new DateTimeImmutable()
        );

        try {
            $this->recalculation->recalculate($event->getTransaction(), $change, true);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, sprintf('The rewards of transaction %d could not be worked out again after its refund was delivered again.', $event->getTransaction()->getId()));
        }
    }
}
