<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Inbound\Service\Services\TestSaleService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * Remembers each opportunity and engagement a test opens, so deleting the
 * test data finds them ({@see \Siren\Inbound\Service\Services\TestSaleEraser}).
 *
 * A test sale an admin sends opens a visit of its own. A Stripe test-mode
 * purchase is usually credited through a visit the storefront script
 * recorded first, which is the merchant's own click on a referral link and
 * not part of the test. The purchase can still open records of its own: an
 * opportunity for a collaborator's coupon or an owned product, and the
 * engagements a coupon or a product sale adds. Each of those is kept under
 * the test sale type while the test runs. The eraser deletes what is kept
 * there and leaves every other visit as it was.
 *
 * It reads the records as they are written, so an engagement that already
 * existed and only gained score is never taken for the test's own.
 *
 * @implements CanHandle<RecordCreated>
 */
class RememberTestRecords implements CanHandle
{
    public function __construct(
        protected TestSaleContext $testSales,
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecordCreated $event
     */
    public function handle(Event $event): void
    {
        if (!$this->testSales->isActive()) {
            return;
        }

        $record = $event->getRecord();

        if ($record instanceof Opportunity) {
            $this->remember('opportunity', $record->getId());
        } elseif ($record instanceof Engagement) {
            $this->remember('engagement', $record->getId());
        }
    }

    protected function remember(string $localType, int $localId): void
    {
        try {
            $this->mappings->create([
                'localId' => $localId,
                'localType' => $localType,
                'externalId' => $localType . ':' . $localId,
                'externalType' => TestSaleService::BINDING_TYPE,
            ]);
        } catch (DuplicateEntryException $e) {
            // Already remembered.
        } catch (DatastoreErrorException $e) {
            // The record stays a test record. Only its deletion with the
            // test data is lost, so the test itself goes on.
            $this->logger->logException($e, 'A test record could not be remembered for deletion.');
        }
    }
}
