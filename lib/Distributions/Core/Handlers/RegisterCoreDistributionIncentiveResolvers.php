<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Service\DistributionIncentiveResolvers\EvenlySharedPool;
use Siren\Distributions\Service\DistributionIncentiveResolvers\PerformanceSharePool;
use Siren\Distributions\Service\DistributionIncentiveResolvers\TopScoreWins;
use Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated;

/**
 * @implements CanHandle<IncentiveResolverRegistryInitiated>
 */
class RegisterCoreDistributionIncentiveResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addStrategy(EvenlySharedPool::class);
        $event->addStrategy(PerformanceSharePool::class);
        $event->addStrategy(TopScoreWins::class);
    }
}