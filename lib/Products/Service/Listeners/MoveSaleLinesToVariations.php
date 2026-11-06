<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleLineVariationsIdentified;
use Siren\Products\Core\Services\SaleLineVariations;

/**
 * Moves an earlier sale's lines to the variations its store says they sold,
 * where product records are kept: on a WordPress install that keeps its own
 * records, and on Siren Cloud for a store that sends them.
 *
 * A store database fault is thrown back, so the sender tries again: Siren
 * Cloud answers it as a failure the connected site retries, and a WordPress
 * install's pass reads the same page again later. Moving lines again is
 * safe. Anything else is logged, since sending it again would change
 * nothing. An order with no recorded sale is taken and changes nothing.
 *
 * @implements CanHandle<SaleLineVariationsIdentified>
 */
class MoveSaleLinesToVariations implements CanHandle
{
    public function __construct(
        protected SaleLineVariations $variations,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param SaleLineVariationsIdentified $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->variations->relinkOrder($event->getBindingType(), $event->getBindingId(), $event->getLines());
        } catch (DatastoreErrorException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not move an earlier sale\'s lines to their variations.', [
                'bindingType' => $event->getBindingType(),
                'bindingId' => $event->getBindingId(),
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
