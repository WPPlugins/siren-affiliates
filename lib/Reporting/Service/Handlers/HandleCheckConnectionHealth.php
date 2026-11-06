<?php

namespace Siren\Reporting\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Reporting\Core\Tasks\CheckConnectionHealth;
use Siren\Reporting\Service\Services\ConnectionHealthService;
use Throwable;

/**
 * Scans every organization's connections and checks the idle ones.
 *
 * The durable worker runs with no org context and the records are tenant
 * scoped, so this sets each org in turn. One org's failure is logged and the
 * check moves on.
 *
 * @implements CanHandleTask<CheckConnectionHealth>
 */
class HandleCheckConnectionHealth implements CanHandleTask
{
    public function __construct(
        protected ConnectionHealthService $health,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CheckConnectionHealth $task
     */
    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());
                $this->health->scan();
            } catch (Throwable $e) {
                $this->logger->error("connection health check: could not check connections for org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
