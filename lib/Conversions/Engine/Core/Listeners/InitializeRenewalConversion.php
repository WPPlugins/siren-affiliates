<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Engine\Core\Services\RenewalEngagementLocator;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Exceptions\TransactionAlreadyRecorded;
use Siren\Transactions\Core\Services\TransactionCreateService;

/**
 * @implements CanHandle<RenewalTriggered>
 */
class InitializeRenewalConversion implements CanHandle
{
    protected EventStrategy                      $eventStrategy;
    protected RenewalEngagementLocator           $renewalEngagements;
    protected LoggerStrategy                     $logger;
    protected TransactionCreateService|EventStrategy $transactionCreateService;

  public function __construct(
      TransactionCreateService $transactionCreateService,
      EventStrategy $eventStrategy,
      RenewalEngagementLocator $renewalEngagements,
      LoggerStrategy $loggerStrategy)
    {
        $this->transactionCreateService = $transactionCreateService;
        $this->renewalEngagements = $renewalEngagements;
        $this->logger = $loggerStrategy;
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * The engagements a renewal of the original sale may pay, from the sale
     * as it stood (see {@see RenewalEngagementLocator}). A failed read is
     * logged and finds none, so nothing is renewed.
     *
     * @param Transaction $originalTransaction
     *
     * @return Engagement[]
     */
    protected function getOriginalEngagements(Transaction $originalTransaction)
    {
        try {
            return $this->renewalEngagements->forOriginalTransaction($originalTransaction);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return [];
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        try {
            $transaction = $this->transactionCreateService->maybeCreateTransaction($event->getTransactionDetails(), $event->getBindingId(), $event->getBindingDataType());
        } catch (TransactionAlreadyRecorded $e) {
            // This renewal order is already recorded, by an earlier or a
            // concurrent delivery. Its conversions belong to that one.
            return;
        }
        $originalEngagements = $this->getOriginalEngagements($event->getOriginalTransaction());

        if(empty($originalEngagements)){
            return;
        }

        $this->eventStrategy->broadcast(new ConversionRenewed(
            $originalEngagements,
            $transaction,
            'renewal',
            $event->getBindingId(),
            $event->getBindingDataType(),
            $event->getOriginalTransaction(),
        ));
    }
}
