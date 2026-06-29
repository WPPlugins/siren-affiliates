<?php

namespace Siren\Utilities\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Utilities\Service\Executors\RepairJobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Services\JobService;

/**
 * Loads the map of repair-id → live jobId for the current tenant and
 * stashes it on the request under {@see LIVE_JOBS_PARAM}. The
 * ListRepairs controller reads this map to populate the
 * `activeJobId` field on each action without having to run the
 * lookup inline.
 *
 * A "live" repair is one with a queued or running job; completed /
 * failed jobs don't count. The limit is generous — tenants running
 * more than {@see LIVE_JOBS_LIMIT} concurrent repairs at once would
 * be an operational anomaly worth investigating on its own.
 */
class PreloadLiveRepairJobsMiddleware implements Middleware
{
    public const LIVE_JOBS_PARAM = '_liveRepairJobs';

    private const LIVE_JOBS_LIMIT = 100;

    public function __construct(protected JobService $jobs)
    {
    }

    public function process(Request $request): void
    {
        $running = $this->jobs->listRecent(
            RepairJobExecutor::TYPE,
            [Job::STATUS_QUEUED, Job::STATUS_RUNNING],
            self::LIVE_JOBS_LIMIT
        );

        $bySubtype = [];
        foreach ($running as $job) {
            $subtype = $job->getSubtype();
            if ($subtype !== null) {
                $bySubtype[$subtype] = $job->getJobId();
            }
        }

        $request->setParam(self::LIVE_JOBS_PARAM, $bySubtype);
    }
}
