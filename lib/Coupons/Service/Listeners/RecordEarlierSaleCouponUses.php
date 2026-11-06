<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\EarlierSaleCouponsIdentified;
use Siren\Coupons\Service\Services\CouponUseRecorder;
use Siren\Coupons\Service\Services\RenewalSales;
use Siren\Coupons\Service\Services\SaleCouponUseImport;
use Siren\Customers\Service\Services\SaleOpportunity;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Records the coupon uses a moved store's connector read from an earlier
 * order on its copied Siren Cloud sale.
 *
 * The sale is found through the order's mapping, such as
 * `wc_order@property:7` and the order number, and each code with a coupon
 * record, whether or not a collaborator holds it, becomes a use linked to the coupon, the store copy, the sale and the
 * sale's opportunity, dated when the sale was made
 * ({@see CouponUseRecorder::recordEarlierSale()}). A sale already holding the
 * use keeps it, so the same order sent again changes nothing. A sale deleted
 * since it was copied, a test sale and a renewal ({@see RenewalSales}) are
 * skipped, as the live path links uses to sales only. Any other failure is
 * thrown, so the forwarded event is undone and sent again.
 *
 * @implements CanHandle<EarlierSaleCouponsIdentified>
 */
final class RecordEarlierSaleCouponUses implements CanHandle
{
    public function __construct(
        private MappingDatastore $mappings,
        private TransactionDatastore $transactions,
        private SaleOpportunity $opportunities,
        private CouponUseRecorder $recorder,
        private RenewalSales $renewals,
        private LoggerStrategy $logger
    ) {
    }

    /**
     * @param EarlierSaleCouponsIdentified $event
     */
    public function handle(Event $event): void
    {
        if ($event->getCodes() === []) {
            return;
        }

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
            $this->logger->info('A moved sale was deleted before its coupon uses arrived, so it was skipped.', ['transactionId' => $rows[0]->getLocalId()]);

            return;
        }

        // Uses are linked to sales only, as the live path links them.
        if (!$transaction instanceof Transaction || $transaction->isTest() || $this->renewals->isRenewal($transaction)) {
            return;
        }

        $opportunityId = $this->opportunities->of($transaction);
        $source = SaleCouponUseImport::sourceOf($event->getBindingType());

        foreach ($event->getCodes() as $code) {
            $this->recorder->recordEarlierSale($code, $source, $opportunityId, $transaction->getId(), $transaction->getCreatedDate());
        }
    }
}
