<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Standard service for calculating reward pools.
 * Gets engagement, calculates pool amount, wraps in Amount with currency.
 */
class StandardRewardPoolCalculationService
{
    protected EngagementDatastore $engagementDatastore;
    protected CurrencyFromGroupIncentiveService $currencyProvider;
    protected LoggerStrategy $logger;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        CurrencyFromGroupIncentiveService $currencyProvider,
        LoggerStrategy $logger
    ) {
        $this->engagementDatastore = $engagementDatastore;
        $this->currencyProvider = $currencyProvider;
        $this->logger = $logger;
    }

    /**
     * Calculate the reward pool by retrieving engagement and building Amount.
     *
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param callable $poolCalculator Function that calculates the raw pool amount: fn(int $programId, Conversion $conversion, ?Transaction $transaction): int
     * @return Amount|null
     */
    public function calculateRewardPool(Conversion $conversion, ?Transaction $transaction, callable $poolCalculator): ?Amount
    {
        try {
            /** @var Engagement $binding */
            $binding = $this->engagementDatastore->find($conversion->getEngagementId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        $pool = $poolCalculator($binding->getProgramId(), $conversion, $transaction);

        $currency = $this->currencyProvider->buildCurrency($binding->getProgramId());

        return $currency === null ? null : new Amount($pool, $currency);
    }
}
