<?php

namespace Siren\Incentives\Service\Strategies;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Incentives\Service\Services\CurrencyFromGroupIncentiveService;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Reward pool calculation for fixed amount per transaction.
 */
class SaleFixedPerTransactionRewardPoolCalculation
{
    protected EngagementDatastore $engagementDatastore;
    protected CurrencyFromGroupIncentiveService $currencyProvider;
    protected LoggerStrategy $logger;
    protected IncentiveConfigDatastore $incentiveConfigDatastore;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        CurrencyFromGroupIncentiveService $currencyProvider,
        LoggerStrategy $logger,
        IncentiveConfigDatastore $incentiveConfigDatastore
    ) {
        $this->engagementDatastore = $engagementDatastore;
        $this->currencyProvider = $currencyProvider;
        $this->logger = $logger;
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
    }

    /**
     * Calculates the reward pool amount for a fixed amount per transaction.
     *
     * @param Conversion $conversion The conversion associated with this reward calculation.
     * @param Transaction|null $transaction The transaction for which to calculate the reward, or null if unavailable.
     * @return Amount|null The calculated reward pool amount, or null if the transaction is unavailable or calculation fails.
     * @see IncentiveResolver::getRewardAmount()
     * @see SaleFixedPerProductRewardPoolCalculation::getRewardPool()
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
        $pool = (int) $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerTransaction', 0);

        // A program that pays nothing earns nothing, so it records no win.
        if ($pool <= 0) {
            return null;
        }

        $currency = $this->currencyProvider->buildCurrency($programId);

        return $currency === null ? null : new Amount($pool, $currency);
    }
}
