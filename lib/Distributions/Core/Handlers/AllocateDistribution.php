<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;
use Siren\Commerce\Models\Currency;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastore;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Distributions\Core\Events\DistributionCompleted;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Distributions\Core\Services\DistributorPoolPercentageResolver;
use Siren\Distributions\Service\Services\DistributionIncentiveResolverRegistryService;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Models\Metric;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Models\Obligation;

/**
 * @extends CanHandle<DistributionCompleted>
 */
class AllocateDistribution implements CanHandle
{

    protected MetricDatastore $metrics;
    protected LoggerStrategy $logger;
    protected DistributorDatastore $distributors;
    protected DistributionIncentiveResolverRegistryService $resolvers;
    protected CurrencyProviderService $currencyProvider;
    protected ObligationDatastore $obligations;
    protected AllocationDatastore $allocations;
    protected EventStrategy $events;
    protected DistributorPoolPercentageResolver $poolPercentages;

    public function __construct(
        MetricDatastore                              $metrics,
        DistributorDatastore                         $distributor,
        LoggerStrategy                               $logger,
        DistributionIncentiveResolverRegistryService $resolverRegistry,
        CurrencyProviderService                      $currencyProvider,
        AllocationDatastore                          $allocations,
        DistributorPoolPercentageResolver            $poolPercentages,
        ObligationDatastore                          $obligations,
        EventStrategy $events
    )
    {
        $this->poolPercentages = $poolPercentages;
        $this->events = $events;
        $this->allocations = $allocations;
        $this->obligations = $obligations;
        $this->currencyProvider = $currencyProvider;
        $this->resolvers = $resolverRegistry;
        $this->distributors = $distributor;
        $this->logger = $logger;
        $this->metrics = $metrics;
    }

    /**
     * @param Distribution $distribution
     * @return Metric[]
     */
    protected function getMetrics(Distribution $distribution): ?array
    {
        try {
            /** @var Metric[] */
            return $this->metrics->getMetricsForDistribution($distribution->getId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * @param Distribution $distribution
     * @return ?Distributor
     */
    protected function getDistributor(Distribution $distribution): ?Distributor
    {
        try {
            /** @var Distributor */
            return $this->distributors->find($distribution->getDistributorId());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }

    protected function getResolver(Distributor $distributor): ?DistributionIncentiveResolver
    {
        return $this->resolvers->get($distributor->getDistributionResolver());
    }

    protected function getCurrency(Distributor $distributor): Currency
    {
        $units = $this->currencyProvider->getCurrencyFromCode($distributor->getUnits());

        if (!$units) {
            $units = $this->currencyProvider->getDefaultCurrency();
        }

        return $units;
    }

    protected function getPool(Distributor $distributor, Distribution $distribution): Amount
    {
        $percentage = ($this->poolPercentages->resolve($distributor->getId()) ?? 0) / 100;

        return new Amount($distribution->getValue() * $percentage, $this->getCurrency($distributor));
    }

    public function handle(Event $event): void
    {
        $distribution = $event->getDistribution();
        $metrics = $this->getMetrics($distribution);

        if (empty($metrics)) {
            return;
        }

        $distributor = $this->getDistributor($distribution);

        if (empty($distributor)) {
            return;
        }

        $resolver = $this->getResolver($distributor);

        if (!$resolver) {
            return;
        }

        foreach ($metrics as $metric) {
            $amount = $resolver->getRewardAmount(
                $this->getPool($distributor, $distribution),
                $metric,
                $distribution
            );

            if ($amount->getValue() > 0) {
                /** @var Obligation $obligation */
                $obligation = $this->obligations->create([
                    'collaboratorId' => $metric->getCollaboratorId(),
                    'status' => 'draft',
                    'awardType' => $amount->getCurrency()->getId(),
                    'value' => $amount->getValue(),
                ]);

                // Broadcast the canonical "an obligation has been issued"
                // signal so downstream listeners (notes, reporting balances,
                // etc.) can react. Distribution-driven obligations are not
                // tied to a single conversion, so the conversion id is null.
                $this->events->broadcast(new ObligationIssued($obligation, null));

                $allocation = $this->allocations->create([
                    'distributionId' => $distribution->getId(),
                    'obligationId' => $obligation->getId(),
                    'status' => 'complete'
                ]);
                $this->events->broadcast(new AllocationCompleted($allocation));

            }
        }
    }
}
