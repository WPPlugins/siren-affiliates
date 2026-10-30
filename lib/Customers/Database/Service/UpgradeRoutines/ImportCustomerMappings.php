<?php

namespace Siren\Customers\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Service\Services\CustomerMappingImport;

/**
 * Builds this install's customer records from the older mapping rows, after
 * {@see CreateCustomerTables} made the tables. See
 * {@see CustomerMappingImport}: nothing is merged, the mapping rows stay,
 * and running it again changes nothing.
 *
 * It stores what it brought over, for the parity check on the Tools page.
 */
class ImportCustomerMappings implements UpgradeRoutine
{
    public const COUNTS_TYPE = 'customers';
    public const COUNTS_SUBTYPE = 'mappingImport';
    public const COUNTS_KEY = 'counts';

    public function __construct(
        protected CustomerMappingImport $import,
        protected ConfigDatastore $configs
    ) {
    }

    /**
     * The release that ships the customer tables, as {@see CreateCustomerTables}.
     */
    public static function getTargetVersion(): string
    {
        return CreateCustomerTables::getTargetVersion();
    }

    public function up(): void
    {
        $counts = $this->import->run();

        $this->configs->setConfig(self::COUNTS_TYPE, self::COUNTS_SUBTYPE, self::COUNTS_KEY, (string) json_encode($counts + ['at' => time()]));
    }
}
