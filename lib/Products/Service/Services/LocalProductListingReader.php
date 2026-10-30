<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Products\Core\Interfaces\ProductListingReader;
use Siren\Products\Core\Services\ProductRecordService;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * A WordPress install's own product records. The install is one store, so
 * its listings are Property 0's.
 */
class LocalProductListingReader implements ProductListingReader
{
    public function __construct(
        protected ProductRecordService $records,
        protected ProductCatalog $catalog,
        protected LoggerStrategy $logger
    ) {
    }

    public function productOfListing(string $integration, string $platformId): ?array
    {
        try {
            $listing = $this->records->find(Fields::EVERY_PROPERTY, $integration, $platformId);

            /** @phpstan-ignore return.type (ProductCatalog::present() returns the documented shape) */
            return $listing === null ? null : $this->catalog->one($listing->getProductId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    public function readsFromCloud(): bool
    {
        return false;
    }
}
