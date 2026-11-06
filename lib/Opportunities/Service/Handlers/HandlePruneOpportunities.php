<?php

namespace Siren\Opportunities\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Opportunities\Core\Tasks\PruneOpportunities;
use Siren\Opportunities\Service\Services\OpportunityPruningDispatcher;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Throwable;

/** @implements CanHandleTask<PruneOpportunities> */
class HandlePruneOpportunities implements CanHandleTask
{
    public function __construct(
        protected OpportunityPruningDispatcher $dispatcher,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger
    ) {}

    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());
                $this->dispatcher->dispatch();
            } catch (Throwable $e) {
                $this->logger->error("opportunity pruning: could not queue purge for org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
