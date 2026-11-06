<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Opportunities\Service\Repairs\PurgeStaleOpportunitiesRepair;
use Siren\Utilities\Service\Executors\RepairJobExecutor;

class OpportunityPruningDispatcher
{
    public function __construct(protected JobService $jobs, protected TaskStrategy $tasks) {}

    public function dispatch(): void
    {
        $repair = PurgeStaleOpportunitiesRepair::getId();
        if ($this->jobs->hasLiveJobOfType(RepairJobExecutor::TYPE, $repair)) {
            return;
        }

        $job = $this->jobs->enqueue(RepairJobExecutor::TYPE, ['args' => []], $repair);
        $this->tasks->dispatch(new JobTask($job->getJobId()));
    }
}
