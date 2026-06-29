<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Events\DistributionCompleted;
use Siren\Distributions\Core\Tasks\CompleteDistribution;

/**
 * @implements CanHandleTask<CompleteDistribution>
 */
class HandleDistributionCompletion implements CanHandleTask
{
    public function __construct(
        public DistributionDatastore $distributionDatastore,
        public EventStrategy $event
    )
    {

    }

    public function handle(Task $task): void
    {
        $this->distributionDatastore->update($task->distribution->getId(), [
            'status' => 'complete',
        ]);

        /** @var Distribution $distribution */
        $distribution = $this->distributionDatastore->find($task->distribution->getId());

        $this->event->broadcast(new DistributionCompleted($distribution));
    }
}
