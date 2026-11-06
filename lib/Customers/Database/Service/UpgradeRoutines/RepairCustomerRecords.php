<?php

namespace Siren\Customers\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Service\Services\CustomerRecordRepair;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Customers\Core\Tasks\ImportEarlierSaleCustomers;

/**
 * Puts right the customer records the first customer import made, and keeps
 * the customers of the sales it left out.
 *
 * 1. {@see CustomerRecordRepair} takes apart each customer made from several
 *    accounts, which the import made from a browser that carried several,
 *    and builds them again from the older mapping rows. It writes no mapping
 *    row and keeps every collaborator link.
 * 2. It dispatches {@see ImportEarlierSaleCustomers}, which keeps the
 *    customer each earlier sale names, read from the store's own order, as
 *    every sale since keeps its own. That runs in a later request, because
 *    an update runs while plugins load, before WooCommerce can read an
 *    order.
 *
 * It runs after {@see ImportCustomerMappings}, so a site that updates from
 * before customer records gets the corrected import and then its buyers, and
 * a site that already ran the first import is repaired. Running it again
 * changes nothing. It stores what it did, for the Tools page.
 */
class RepairCustomerRecords implements UpgradeRoutine
{
    public const COUNTS_TYPE = 'customers';
    public const COUNTS_SUBTYPE = 'repair';
    public const COUNTS_KEY = 'counts';

    public function __construct(
        protected CustomerRecordRepair $repair,
        protected DelayedTaskStrategy $delayed,
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        $repaired = $this->repair->run();

        $this->configs->setConfig(self::COUNTS_TYPE, self::COUNTS_SUBTYPE, self::COUNTS_KEY, (string) json_encode([
            'customersRebuilt' => $repaired['customers'],
            'accountsSeparated' => $repaired['accounts'],
            'at' => time(),
        ]));

        try {
            $this->delayed->dispatchAfter(new ImportEarlierSaleCustomers(), 0);
        } catch (TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The customers of earlier sales could not be brought over.');
        }
    }
}
