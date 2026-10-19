<?php

namespace Siren\Transactions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;

/**
 * An order has its sale once the engine linked a transaction to it. A read
 * failure is logged and counts as no sale.
 */
class MappedOrderSaleHistory implements OrderSaleHistory
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    public function hasSale(int|string $orderId, string $orderType): bool
    {
        try {
            $this->mappings->getByExternalId($orderId, $orderType, 'transaction');

            return true;
        } catch (RecordNotFoundException $e) {
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }
}
