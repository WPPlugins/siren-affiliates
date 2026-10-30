<?php

namespace Siren\Jobs\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Jobs\Core\Tasks\PruneJobs;
use Siren\Jobs\Service\Services\JobRetentionService;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Throwable;

/**
 * Removes old finished jobs in every org.
 *
 * The durable worker runs with no org context, and jobs are tenant scoped, so
 * this sets each org in turn before calling
 * {@see JobRetentionService::sweep()}. One org's failure is logged and the
 * sweep moves on. Only Siren Cloud dispatches it. WordPress, with one tenant,
 * runs the sweep from its own cron.
 *
 * @implements CanHandleTask<PruneJobs>
 */
class HandlePruneJobs implements CanHandleTask
{
    public function __construct(
        protected JobRetentionService $retention,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PruneJobs $task
     */
    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());
                $this->retention->sweep();
            } catch (Throwable $e) {
                $this->logger->error("job retention sweep: could not prune jobs for org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
