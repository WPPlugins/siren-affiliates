<?php

namespace Siren\Distributions\Service\DistributionIncentiveResolvers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Num;
use Siren\Commerce\Models\Amount;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastore;
use Siren\Metrics\Core\Models\Metric;

class EvenlySharedPool implements DistributionIncentiveResolver
{
    protected MetricDatastore $metricDatastore;

    public function __construct(MetricDatastore $metricDatastore)
    {
        $this->metricDatastore = $metricDatastore;
    }

    /** @inheritDoc */
  public function getRewardAmount(Amount $rewardPool, Metric $currentBinding, Distribution $distribution): Amount
    {
        $metricCount = $this->metricDatastore->getCollaboratorCountForDistribution($distribution->getId());
        $share = Num::getDividedInt($rewardPool->getValue(), $metricCount);

        return new Amount($share, $rewardPool->getCurrency());
    }

    /** @inheritDoc */
    public static function getId(): string
    {
        return 'evenlySharedPool';
    }

    public static function getName(): string
    {
        return 'Shared Engagement Pool';
    }
}
