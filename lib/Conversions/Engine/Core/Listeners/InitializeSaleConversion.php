<?php

namespace Siren\Conversions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Commerce\Events\SaleInitialized;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\SaleReadyToAward;
use Siren\Conversions\Engine\Core\Services\SaleOutcomeAnnouncer;

/**
 * Starts the awards for a sale once {@see RecordSale} has written its
 * transaction and the records kept about it.
 *
 * A sale with no opportunity stops here. Its transaction and customer are
 * recorded, and nothing ties it to a collaborator, so no engagement,
 * conversion, obligation or metric is worked out for it, and nothing is
 * metered.
 *
 * Any other sale raises {@see SaleInitialized}, then
 * {@see ConversionInitialized} carrying the transaction that was recorded,
 * so programs award on it. When no program awarded anything and the sale's
 * visitor had an engagement, the sale is announced as a near miss
 * ({@see SaleOutcomeAnnouncer}).
 *
 * @implements CanHandle<SaleReadyToAward>
 */
class InitializeSaleConversion implements CanHandle
{
    protected EventStrategy $eventStrategy;

    /**
     * @param SaleOutcomeAnnouncer|null $outcome Announces a sale that earned nothing. The container always supplies it.
     */
    public function __construct(EventStrategy $eventStrategy, protected ?SaleOutcomeAnnouncer $outcome = null)
    {
        $this->eventStrategy = $eventStrategy;
    }

    /**
     * @param SaleReadyToAward $event
     */
    public function handle(Event $event): void
    {
        $sale = $event->getSale();
        $opportunityId = $sale->getOpportunityId();

        if ($opportunityId === null) {
            return;
        }

        $this->eventStrategy->broadcast(new SaleInitialized(
          $opportunityId,
          $sale->getTransactionDetails(),
          $sale->getSource(),
          $sale->getBindingDataType(),
          $sale->getBindingId()
        ));

        $this->eventStrategy->broadcast(new ConversionInitialized(
            $opportunityId,
            $event->getTransaction(),
            'sale',
            $sale->getBindingId(),
            $sale->getBindingDataType(),
        ));

        $this->outcome?->announceWhenNothingWasEarned($event->getTransaction(), $opportunityId);
    }
}
