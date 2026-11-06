<?php

namespace Siren\Transactions\Engine\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\EarlierOrderRefundsFound;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Interfaces\HistoricalRefundRepair;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Fills in the refund lines a store moved to Siren Cloud read from one of
 * its earlier orders ({@see HistoricalRefundRepair}).
 *
 * An order Siren holds no sale for, or a sale deleted since, is skipped,
 * since sending it again changes nothing. Any other failure is thrown, so
 * the forwarded event is undone and sent again rather than lost.
 *
 * @implements CanHandle<EarlierOrderRefundsFound>
 */
class RecordEarlierOrderRefunds implements CanHandle
{
    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected HistoricalRefundRepair $repair
    ) {
    }

    /**
     * @param EarlierOrderRefundsFound $event
     */
    public function handle(Event $event): void
    {
        $rows = Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            ['column' => 'externalType', 'operator' => '=', 'value' => $event->getBindingType()],
            ['column' => 'externalId', 'operator' => '=', 'value' => $event->getBindingId()],
        ], 1), Mapping::class);

        if ($rows === []) {
            return;
        }

        try {
            $transaction = $this->transactions->find($rows[0]->getLocalId());
        } catch (RecordNotFoundException $e) {
            return;
        }

        if (!$transaction instanceof Transaction || $transaction->isTest()) {
            return;
        }

        $this->repair->repair($transaction, $event->getHistory());
    }
}
