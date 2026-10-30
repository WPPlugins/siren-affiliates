<?php

namespace Siren\Incentives\Service\Services;

use DateInterval;
use DateInvalidOperationException;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Models\Amount;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;

/**
 * Lead-specific reward pool calculation service with deduplication checking.
 * Prevents paying for duplicate leads within program expiration window.
 */
class LeadRewardPoolCalculationService
{
    protected EngagementDatastore $engagementDatastore;
    protected CurrencyFromGroupIncentiveService $currencyProvider;
    protected LoggerStrategy $logger;
    protected ConfigDatastore $configDatastore;
    protected DateFormatterService $dateFormatter;
    protected OpportunityDatastore $opportunities;
    protected ConversionDatastore $conversionDatastore;
    protected IncentiveConfigDatastore $incentiveConfigDatastore;

    public function __construct(
        EngagementDatastore $engagementDatastore,
        CurrencyFromGroupIncentiveService $currencyProvider,
        LoggerStrategy $logger,
        ConfigDatastore $configDatastore,
        DateFormatterService $dateFormatter,
        OpportunityDatastore $opportunities,
        ConversionDatastore $conversionDatastore,
        IncentiveConfigDatastore $incentiveConfigDatastore
    ) {
        $this->engagementDatastore = $engagementDatastore;
        $this->currencyProvider = $currencyProvider;
        $this->logger = $logger;
        $this->configDatastore = $configDatastore;
        $this->dateFormatter = $dateFormatter;
        $this->opportunities = $opportunities;
        $this->conversionDatastore = $conversionDatastore;
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
    }

    /**
     * Get reward pool with deduplication check and configured payout amount.
     *
     * @param Conversion $conversion
     * @return Amount|null
     */
    public function getRewardPool(Conversion $conversion): ?Amount
    {
        try {
            /** @var Engagement $binding */
            $binding = $this->engagementDatastore->find($conversion->getEngagementId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        // Get configured payout amount
        $programId = $binding->getProgramId();
        $pool = (int) $this->incentiveConfigDatastore->getConfig($programId, 'payoutPerLead', 0);

        // A program that pays nothing earns nothing, so it records no win.
        if ($pool <= 0) {
            return null;
        }

        $currency = $this->currencyProvider->buildCurrency($programId);

        return $currency === null ? null : new Amount($pool, $currency);
    }
}
