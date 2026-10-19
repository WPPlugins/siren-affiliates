<?php

namespace Siren\Incentives\Service\Strategies;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Services\TransactionCompilerService;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Incentives\Service\Services\CurrencyFromGroupIncentiveService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Reward pool calculation for fixed amount per product sold.
 */
class SaleFixedPerProductRewardPoolCalculation
{
    protected EngagementDatastore $engagementDatastore;
    protected CurrencyFromGroupIncentiveService $currencyProvider;
    protected LoggerStrategy $logger;
    protected IncentiveConfigDatastore $incentiveConfigDatastore;
    protected TransactionCompilerService $transactionCompilerService;
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected ProgramTransactionCompilerDatastore $programTransactionCompilerDatastore;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        CurrencyFromGroupIncentiveService $currencyProvider,
        LoggerStrategy $logger,
        IncentiveConfigDatastore $incentiveConfigDatastore,
        TransactionCompilerService $transactionCompilerService,
        TransactionDetailDatastore $transactionDetailDatastore,
        ProgramTransactionCompilerDatastore $programTransactionCompilerDatastore
    ) {
        $this->engagementDatastore = $engagementDatastore;
        $this->currencyProvider = $currencyProvider;
        $this->logger = $logger;
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
        $this->transactionCompilerService = $transactionCompilerService;
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->programTransactionCompilerDatastore = $programTransactionCompilerDatastore;
    }

    /**
     * Calculates the reward pool amount for a fixed amount per product sold in a transaction.
     * The amount is paid once per unit, so the quantity of every qualifying line counts.
     *
     * @param Conversion $conversion The conversion associated with this reward calculation.
     * @param Transaction|null $transaction The transaction containing product details, or null if unavailable.
     * @return Amount|null The calculated reward pool amount, or null if the transaction is unavailable or calculation fails.
     * @see IncentiveResolver::getRewardAmount()
     * @see SaleFixedPerTransactionRewardPoolCalculation::getRewardPool()
     * @see SaleTransactionPercentageRewardPoolCalculation::getRewardPool()
     */
    public function getRewardPool(Conversion $conversion, ?Transaction $transaction): ?Amount
    {
        if (!$transaction) {
            return null;
        }

        try {
            /** @var Engagement $binding */
            $binding = $this->engagementDatastore->find($conversion->getEngagementId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        $programId = $binding->getProgramId();
        $rate = $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerProduct', 0);

        $details = $this->compileTransactionDetails($programId, $transaction, $conversion, [
            ['column' => 'type', 'operator' => 'IN', 'value' => ['product', 'subscription']]
        ]);

        // Pay for each unit sold. A line of three units is three products, not one.
        $units = array_reduce(
            $details,
            fn(int $total, TransactionDetail $detail) => MoneyMath::add($total, max(0, $detail->getQuantity())),
            0
        );

        $pool = MoneyMath::multiply($units, (int) $rate);

        $currency = $this->currencyProvider->buildCurrency($programId);

        return $currency === null ? null : new Amount($pool, $currency);
    }

    protected function getTransactionDetails(Transaction $transaction, array $args = []): array
    {
        try {
            $args[] = ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()];
            return $this->transactionDetailDatastore->andWhere($args);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * @return TransactionDetail[]
     */
    protected function compileTransactionDetails(int $programId, Transaction $transaction, Conversion $conversion, array $args = []): array
    {
        $transactionDetails = $this->getTransactionDetails($transaction, $args);
        try {
            $transactionCompilers = $this->programTransactionCompilerDatastore->getProgramTransactionCompilers($programId);
            return $this->transactionCompilerService->compileTransactionDetailsForProgram($transactionDetails, $transactionCompilers, $programId, $conversion);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }
}
