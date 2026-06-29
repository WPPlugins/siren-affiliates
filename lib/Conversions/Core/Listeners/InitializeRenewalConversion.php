<?php

namespace Siren\Conversions\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Services\TransactionCreateService;

/**
 * @implements CanHandle<RenewalTriggered>
 */
class InitializeRenewalConversion implements CanHandle
{
    protected EventStrategy                      $eventStrategy;
    protected EngagementDatastore                $engagements;
    protected LoggerStrategy                     $logger;
    protected TransactionCreateService|EventStrategy $transactionCreateService;

  public function __construct(
      TransactionCreateService $transactionCreateService,
      EventStrategy $eventStrategy, EngagementDatastore $engagementDatastore, LoggerStrategy $loggerStrategy)
    {
        $this->transactionCreateService = $transactionCreateService;
        $this->logger = $loggerStrategy;
        $this->engagements = $engagementDatastore;
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * @param Transaction $originalTransaction
     *
     * @return array|void
     */
    protected function getOriginalEngagements(Transaction $originalTransaction)
    {
        try {
            return $this->engagements->andWhere([
              ['column' => 'transactionId', 'operator' => '=', 'value' => $originalTransaction->getId()]
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $transaction = $this->transactionCreateService->maybeCreateTransaction($event->getTransactionDetails(), $event->getBindingId(), $event->getBindingDataType());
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
        ));
    }
}