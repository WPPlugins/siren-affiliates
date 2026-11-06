<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * The sales Siren credited from the shopper's activity, the sales recorded
 * on the shopper's opportunities, and the sales a store named the shopper's
 * customer record on.
 *
 * An export lists each sale by date and status. It says a partner of the
 * store was credited, without naming the partner, whose data that is.
 *
 * Erasure keeps the sales, their commissions and payouts, because the
 * merchant's accounting needs them. They hold no name, email or store id of
 * the shopper. Once the other sources have removed the identifiers and
 * retired the opportunities, nothing leads from these records to the shopper.
 */
class SalesSource implements CustomerDataSource
{
    public const RETAINED_MESSAGE = 'Sales and commission records stay for the store\'s accounting, without the links to this customer.';

    public function __construct(
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected TransactionDatastore $transactions,
        protected CustomerTransactionDatastore $customerTransactions
    ) {
    }

    public static function getId(): string
    {
        return 'sales';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $items = [];

        foreach ($this->transactionsOf($subject) as $sale) {
            $transaction = $sale['transaction'];
            $items[] = new CustomerDataItem(
                'siren-customer-sales',
                'Referral program: purchases',
                'sale-' . $transaction->getId(),
                [
                    'Sale record' => (string) $transaction->getId(),
                    'Date' => $transaction->getCreatedDate()->format('Y-m-d H:i:s'),
                    'Status' => $transaction->getStatus(),
                    'Credited to a partner of this store' => $sale['credited'] ? 'Yes' : 'No',
                ]
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        try {
            $count = count($this->transactionsOf($subject));
        } catch (DatastoreErrorException $e) {
            // Nothing is removed here, so a failed count stops nothing.
            return CustomerErasureOutcome::nothing();
        }

        return $count === 0 ? CustomerErasureOutcome::nothing() : new CustomerErasureOutcome(0, $count, [self::RETAINED_MESSAGE]);
    }

    /**
     * @return list<array{transaction: Transaction, credited: bool}>
     * @throws DatastoreErrorException
     */
    protected function transactionsOf(CustomerDataSubject $subject): array
    {
        $engagementIds = [];

        foreach ($subject->getOpportunityIds() as $opportunityId) {
            /** @var list<Engagement> $engagements */
            $engagements = $this->engagements->getEngagementsForOpportunity($opportunityId);

            foreach ($engagements as $engagement) {
                $engagementIds[] = $engagement->getId();
            }
        }

        $transactionIds = [];
        $creditedTransactionIds = [];

        foreach (array_chunk(array_values(array_unique($engagementIds)), 100) as $chunk) {
            /** @var list<Conversion> $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'engagementId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($conversions as $conversion) {
                if ($conversion->getTransactionId() !== null && $conversion->getTransactionId() > 0) {
                    $transactionIds[] = $conversion->getTransactionId();

                    if ($conversion->hasWon()) {
                        $creditedTransactionIds[$conversion->getTransactionId()] = true;
                    }
                }
            }
        }

        // A sale keeps the opportunity it was recorded on, credited or not.
        foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
            /** @var list<Transaction> $recorded */
            $recorded = $this->transactions->andWhere([
                ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($recorded as $transaction) {
                $transactionIds[] = $transaction->getId();
            }
        }

        foreach (array_chunk($subject->getCustomerIds(), 100) as $chunk) {
            /** @var list<CustomerTransaction> $links */
            $links = $this->customerTransactions->andWhere([
                ['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($links as $link) {
                $transactionIds[] = $link->getTransactionId();
            }
        }

        $transactions = [];

        foreach (array_chunk(array_values(array_unique($transactionIds)), 100) as $chunk) {
            /** @var list<Transaction> $found */
            $found = $this->transactions->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($found as $transaction) {
                $transactions[] = [
                    'transaction' => $transaction,
                    'credited' => isset($creditedTransactionIds[$transaction->getId()]),
                ];
            }
        }

        return $transactions;
    }
}
