<?php

namespace Siren\Utilities\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Utilities\Core\Tasks\PruneLogEntries;
use Siren\Utilities\Service\Services\LogRetentionService;
use Throwable;

/**
 * Removes old log entries in every org.
 *
 * The durable worker runs with no org context, and log entries are tenant
 * scoped, so this sets each org in turn before calling
 * {@see LogRetentionService::sweep()}. One org's failure is logged and the
 * sweep moves on. Only Siren Cloud dispatches it.
 *
 * @implements CanHandleTask<PruneLogEntries>
 */
class HandlePruneLogEntries implements CanHandleTask
{
    public function __construct(
        protected LogRetentionService $retention,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PruneLogEntries $task
     */
    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());
                $this->retention->sweep();
            } catch (Throwable $e) {
                $this->logger->error("log retention sweep: could not prune log entries for org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
