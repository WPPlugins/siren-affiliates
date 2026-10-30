<?php

namespace Siren\Incentives\Service\Strategies;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Services\TransactionCompilerService;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Incentives\Service\Services\CurrencyFromGroupIncentiveService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Events\RevenueLinesSelected;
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
    protected ?EventStrategy $events;

    /**
     * @param EventStrategy|null $events Raises {@see RevenueLinesSelected}, so a platform can leave lines out. The container always supplies it.
     */
    public function __construct(
        EngagementDatastore $engagementDatastore,
        CurrencyFromGroupIncentiveService $currencyProvider,
        LoggerStrategy $logger,
        IncentiveConfigDatastore $incentiveConfigDatastore,
        TransactionCompilerService $transactionCompilerService,
        TransactionDetailDatastore $transactionDetailDatastore,
        ProgramTransactionCompilerDatastore $programTransactionCompilerDatastore,
        ?EventStrategy $events = null
    ) {
        $this->events = $events;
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
        $currency = $this->currencyProvider->buildCurrency($programId);

        if ($currency === null) {
            return null;
        }

        $lines = $this->compileTransactionDetails($programId, $transaction, $conversion);

        // Listeners see the lines first. A line in a currency the program
        // does not pay in holds the reward for review. See RevenueLinesSelected.
        if ($this->events !== null && $lines !== []) {
            $selected = new RevenueLinesSelected(
                $transaction,
                RevenueLinesSelected::PAYER_PROGRAM,
                $programId,
                $currency->getId(),
                $lines,
                false,
                $conversion->getId()
            );
            $this->events->broadcast($selected);
            $lines = $selected->getLines();
        }

        // A sale that is worth nothing, such as a free trial's first payment,
        // still gives a pool of nothing. No obligation is made for it, but the
        // winner is recorded, so the trial's renewals pay the collaborator.
        // A program that pays nothing, or whose compilers chose no line, wins
        // nothing at all.
        if ($lines === [] || $rate <= 0) {
            return null;
        }

        $transactionTotal = $this->totalOf($lines);
        // The rate can carry decimals (the editor steps by 0.01). The vendor
        // Num::toPercentageFloat() takes an int, so a 12.5 percent program paid
        // 12 percent. MoneyMath keeps the decimals and stays in integers.
        $pool = MoneyMath::percentageOf($transactionTotal, $rate);

        return new Amount($pool, $currency);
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
        return $this->totalOf($this->compileTransactionDetails($programId, $transaction, $conversion, $args));
    }

    /**
     * @param TransactionDetail[] $lines
     */
    protected function totalOf(array $lines): int
    {
        return Arr::reduce($lines, function (int $acc, TransactionDetail $detail) {
            return MoneyMath::add($acc, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity()));
        }, 0);
    }
}
