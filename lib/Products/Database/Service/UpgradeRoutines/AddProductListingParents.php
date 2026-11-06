<?php

namespace Siren\Products\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Products\Database\Service\Datastores\ProductIdentity\ProductIdentitiesTable;
use Siren\Products\Service\Services\ProductImport;

/**
 * Gives each store listing the parent product it is a variation of, and
 * reads the store's products in again so its variations are listed.
 *
 * 1. {@see TableUpdateStrategy::syncColumns()} adds `parentPlatformId`,
 *    NULL on every existing listing.
 * 2. WooCommerce's products are imported again, as {@see ImportProductRecords}
 *    imports them. WooCommerce now lists variations, each naming its
 *    parent, so they become products under it.
 *
 * Earlier sale lines are moved to their variations by the store's own pass
 * over its orders (see {@see \Siren\Products\Core\Services\SaleLineVariations}).
 * Safe to run more than once. A fresh install gets the column from CREATE
 * TABLE. Siren Cloud adds columns on boot and has no store of its own to
 * read, so this runs on WordPress only.
 */
class AddProductListingParents implements UpgradeRoutine
{
    /** WooCommerce's integration, the one store that sells variations. */
    public const INTEGRATION = 'wc';

    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ProductIdentitiesTable $table,
        protected TableUpdateStrategy $strategy,
        protected ProductImport $import,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet. CREATE TABLE brings the column.
            $this->logger->logException($e, 'Siren could not add variation parents to its product listings.');

            return;
        }

        // Only WooCommerce has variations.
        $this->import->start(self::INTEGRATION);
    }
}
