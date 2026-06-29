<?php

namespace Siren\Distributions\Service\DistributionIncentiveResolvers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Models\Amount;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Models\Metric;

class TopScoreWins implements DistributionIncentiveResolver
{
  protected MetricDatastore $metricDatastore;

  public function __construct(MetricDatastore $metricDatastore)
  {
    $this->metricDatastore = $metricDatastore;
  }

  public function getRewardAmount(Amount $rewardPool, Metric $currentBinding, Distribution $distribution) : Amount
  {
    $topBinding = Arr::first($this->metricDatastore->getMetricsForDistribution(
      $distribution->getId(),
      'score',
      'DESC',
      1
    ));

    if ($currentBinding->getId() !== $topBinding->getId()) {
      return new Amount(0, $rewardPool->getCurrency());
    }

    return $rewardPool;
  }

  /** @inheritDoc */
  public static function getId() : string
  {
    return 'topScoreWins';
  }

  public static function getName() : string
  {
    return 'Top score wins';
  }
}
