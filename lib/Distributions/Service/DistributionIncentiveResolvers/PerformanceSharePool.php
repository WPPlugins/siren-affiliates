<?php

namespace Siren\Distributions\Service\DistributionIncentiveResolvers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Models\Amount;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Incentives\Service\Services\PerformanceWeightedPoolCalculationService;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Models\Metric;

class PerformanceSharePool implements DistributionIncentiveResolver
{
  protected MetricDatastore $metricDatastore;
  protected LoggerStrategy    $logger;
  protected PerformanceWeightedPoolCalculationService $calculationService;

  public function __construct(MetricDatastore $metricDatastore, LoggerStrategy $logger, PerformanceWeightedPoolCalculationService $calculationService)
  {
    $this->logger = $logger;
    $this->metricDatastore = $metricDatastore;
    $this->calculationService = $calculationService;
  }

  public function getRewardAmount(Amount $rewardPool, Metric $currentBinding, Distribution $distribution) : Amount
  {
    try {
      $bindings = $this->metricDatastore->getMetricsForDistribution($distribution->getId());
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return new Amount(0);
    }

    return $this->calculateAmount($rewardPool, $bindings, $currentBinding);
  }

  protected function calculateAmount(Amount $rewardPool, array $engagements, Metric $currentBinding) : Amount
  {
    $totalTriggers = Arr::reduce($engagements, function (int $acc, Metric $engagement) {
      $acc += $engagement->getScore();

      return $acc;
    },0);

    return $this->calculationService->calculateAmount($rewardPool, $totalTriggers, $currentBinding->getScore());
  }

  /** @inheritDoc */
  public static function getId() : string
  {
    return 'performanceSharedPool';
  }

  public static function getName() : string
  {
    return 'Performance Weighted Pool';
  }
}
