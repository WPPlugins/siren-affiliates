<?php

namespace Siren\Incentives\Service\Strategies;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Helpers\Num;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Distributions\Core\Services\TransactionCompilerService;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Incentives\Service\Services\CurrencyFromGroupIncentiveService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Reward pool calculation for percentage of transaction total.
 */
class SaleTransactionPercentageRewardPoolCalculation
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
     * Calculates the reward pool amount as a percentage of the transaction total.
     *
     * @param Conversion $conversion The conversion associated with this reward calculation.
     * @param Transaction|null $transaction The transaction for which to calculate the reward, or null if unavailable.
     * @return Amount|null The calculated reward pool amount, or null if the transaction is unavailable or calculation fails.
     * @see IncentiveResolver::getRewardAmount()
     * @see SaleFixedPerProductRewardPoolCalculation::getRewardPool()
     * @see SaleFixedPerTransactionRewardPoolCalculation::getRewardPool()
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
        $rate = $this->incentiveConfigDatastore->getConfig($programId, 'transactionPercent', 0);

        $transactionTotal = $this->getTransactionTotalForProgram($programId, $transaction, $conversion);
        $pool = (int)round($transactionTotal * Num::toPercentageFloat($rate));

        return new Amount($pool, $this->currencyProvider->buildCurrency($programId));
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

    protected function getTransactionTotalForProgram(int $programId, Transaction $transaction, Conversion $conversion, array $args = []): int
    {
        return Arr::reduce($this->compileTransactionDetails($programId, $transaction, $conversion, $args), function (int $acc, TransactionDetail $detail) {
            $acc += $detail->getValue()->getValue() * $detail->getQuantity();
            return $acc;
        }, 0);
    }
}
