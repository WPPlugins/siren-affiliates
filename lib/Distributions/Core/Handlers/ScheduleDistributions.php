<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Events\DistributionHeartbeatInitialized;
use Siren\Distributions\Core\Tasks\CompleteDistribution;

/**
 * @extends CanHandle<DistributionHeartbeatInitialized>
 */
class ScheduleDistributions implements CanHandle
{
    public function __construct(
        protected DistributionDatastore $distributionDatastore,
        protected EventStrategy $event,
        protected TaskStrategy $taskStrategy
    )
    {
    }

    public function handle(Event $event): void
    {
        as_schedule_cron_action(
            time(),
            '0 0 * * *',
            'siren_check_distributors',
            [],
            'siren_check_distributors_heartbeat',
            true
        );

        add_action('siren_check_distributors', function () {
            $distributions = $this->distributionDatastore->getReadyDistributions();

            foreach ($distributions as $distribution) {
                $this->taskStrategy->dispatch(new CompleteDistribution($distribution));
            }
        });
    }
}
