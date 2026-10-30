<?php

namespace Siren\Inbound\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Inbound\Service\Services\InboundTestModeService;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Takes a deleted transaction's link off the Test mode tab's log.
 *
 * A test-mode delivery that recorded a test sale names its transaction, and
 * the tab links to it. When the test data is deleted, or an admin deletes
 * the transaction, the row stays in the log without the link.
 *
 * @implements CanHandle<RecordDeleted>
 */
class UnlinkDeletedTestSales implements CanHandle
{
    public function __construct(
        protected InboundTestModeService $testMode,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecordDeleted $event
     */
    public function handle(Event $event): void
    {
        if ($event->getType() !== Transaction::class) {
            return;
        }

        $transactionId = (int) Arr::get($event->getIdentity(), 'id');

        if ($transactionId <= 0) {
            return;
        }

        try {
            $this->testMode->forgetTransactions([$transactionId]);
        } catch (DatastoreErrorException $e) {
            // The row keeps a link to nothing, which the tab shows as gone.
            $this->logger->logException($e);
        }
    }
}
