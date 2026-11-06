<?php

namespace Siren\Customers\Service\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Customers\Core\Interfaces\SaleCustomerFacts;
use Siren\Customers\Core\Tasks\ImportEarlierSaleCustomers;
use Siren\Customers\Service\Services\SaleCustomerImport;

/**
 * Runs {@see SaleCustomerImport} once the store can read its orders, and
 * stores what it did, for the Tools page.
 *
 * When the store isn't ready yet, as early in a request, it tries again a
 * minute later. A failure is logged, never thrown, and the import skips
 * every sale it already linked, so a later run picks up where it stopped.
 *
 * @implements CanHandleTask<ImportEarlierSaleCustomers>
 */
class HandleImportEarlierSaleCustomers implements CanHandleTask
{
    public const COUNTS_TYPE = 'customers';
    public const COUNTS_SUBTYPE = 'saleImport';
    public const COUNTS_KEY = 'counts';

    /** How long to wait for the store before asking again. */
    public const RETRY_SECONDS = 60;

    public function __construct(
        protected SaleCustomerFacts $facts,
        protected SaleCustomerImport $import,
        protected DelayedTaskStrategy $delayed,
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ImportEarlierSaleCustomers $task
     */
    public function handle(Task $task): void
    {
        if (!$this->facts->isReady()) {
            try {
                $this->delayed->dispatchAfter(new ImportEarlierSaleCustomers(), self::RETRY_SECONDS);
            } catch (TaskDispatchFailedException $e) {
                $this->logger->logException($e, 'The customers of earlier sales could not be brought over later.');
            }

            return;
        }

        try {
            $counts = $this->import->run();
            $this->configs->setConfig(self::COUNTS_TYPE, self::COUNTS_SUBTYPE, self::COUNTS_KEY, (string) json_encode($counts + ['at' => time()]));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The customers of earlier sales could not be brought over.');
        }
    }
}
