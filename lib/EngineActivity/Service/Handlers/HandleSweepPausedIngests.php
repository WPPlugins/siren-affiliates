<?php

namespace Siren\EngineActivity\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Tasks\SweepPausedIngests;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Throwable;

/**
 * Asks for a replay in every org that has paused events waiting and an open engine.
 *
 * Each replay is its own task, dispatched while the org is set, so the
 * durable queue records the org with it and one org's long queue never
 * holds up another's.
 *
 * @implements CanHandleTask<SweepPausedIngests>
 */
class HandleSweepPausedIngests implements CanHandleTask
{
    public function __construct(
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected PausedIngestQueue $queue,
        protected EngineGate $gate,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param SweepPausedIngests $task
     */
    public function handle(Task $task): void
    {
        foreach ($this->orgs->andWhere([]) as $org) {
            try {
                $this->tenantContext->setOrgId($org->getId());

                if ($this->gate->isOpen()) {
                    $this->queue->requestReplay();
                }
            } catch (Throwable $e) {
                // One org's failure must not stop the sweep for the rest.
                $this->logger->error("paused event sweep: could not check org {$org->getId()}: {$e->getMessage()}");
            }
        }
    }
}
