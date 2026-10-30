<?php

namespace Siren\Products\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductsImported;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Products\Core\Services\ProductRecordService;

/**
 * Writes Siren's record of a store's product when the store reports a
 * change, through {@see ProductRecordService}.
 *
 * Created and updated are handled the same way, so a created event that
 * arrives late still lands. An import page records each product on it, and
 * its last page marks the listings the import didn't see as removed.
 *
 * A failure is logged and never thrown back to the store's save.
 *
 * @implements CanHandle<ProductCreated|ProductUpdated|ProductDeleted|ProductsImported>
 */
class RecordStoreProducts implements CanHandle
{
    public function __construct(
        protected ProductRecordService $records,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        try {
            if ($event instanceof ProductCreated || $event instanceof ProductUpdated) {
                $this->records->record($event->getPropertyId(), $event->getProduct());
            } elseif ($event instanceof ProductDeleted) {
                $this->records->remove($event->getPropertyId(), $event->getIntegration(), $event->getPlatformId(), $event->getChangedAt());
            } elseif ($event instanceof ProductsImported) {
                $this->import($event);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Siren could not record a store product change.');
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function import(ProductsImported $event): void
    {
        foreach ($event->getProducts() as $product) {
            if ($product->getIntegration() !== $event->getIntegration()) {
                continue;
            }

            $this->records->record($event->getPropertyId(), $product);
        }

        $startedAt = $event->getCompletedImportStartedAt();

        if ($startedAt !== null) {
            $this->records->pruneUnseen($event->getPropertyId(), $event->getIntegration(), $startedAt);
        }
    }
}
