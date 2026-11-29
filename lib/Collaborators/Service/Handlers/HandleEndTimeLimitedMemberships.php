<?php

namespace Siren\Collaborators\Service\Handlers;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Collaborators\Core\Services\MembershipTimeLimits;
use Siren\Collaborators\Core\Tasks\EndTimeLimitedMemberships;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Throwable;

/**
 * Runs the time limit run in every org.
 *
 * The durable worker runs with no org, and the hold store is scoped to the
 * org on Siren Cloud, so this reads every org with one
 * `OrgDatastore::andWhere([])` and, as HandleReleaseExpiredCreditHolds does,
 * sets each in turn with {@see TenantContextProvider::setOrgId()} and runs
 * {@see MembershipTimeLimits::run()} with the current time. It reads the org
 * that was set before it starts and sets it back after the last org, or
 * clears it when none was set. It reads no plan: an org below Plus still has
 * its time limits ended. One org's failure, `\Error` included, is logged at
 * error, "The time limit run could not run for an org.", with `orgId` and
 * the exception, and the next org runs.
 *
 * Registered and dispatched only by Siren Cloud, by
 * {@see \Siren\SaaS\Queue\ScheduledTaskHandlersInitializer} and its hourly
 * schedule, as HandleReleaseExpiredCreditHolds is. WordPress runs the time
 * limit run from wp-cron through the jobs framework instead.
 *
 * @implements CanHandleTask<EndTimeLimitedMemberships>
 */
class HandleEndTimeLimitedMemberships implements CanHandleTask
{
    public function __construct(
        protected MembershipTimeLimits $timeLimits,
        protected OrgDatastore $orgs,
        protected TenantContextProvider $tenantContext,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Task $task): void
    {
        $before = $this->currentOrg();

        try {
            foreach ($this->orgs->andWhere([]) as $org) {
                try {
                    $this->tenantContext->setOrgId($org->getId());
                    $this->timeLimits->run(new DateTimeImmutable());
                } catch (Throwable $e) {
                    $this->logger->error('The time limit run could not run for an org.', ['orgId' => $org->getId(), 'exception' => $e]);
                }
            }
        } finally {
            if ($before === null) {
                $this->tenantContext->clearOrgId();
            } else {
                $this->tenantContext->setOrgId($before);
            }
        }
    }

    /**
     * The org set before the handler started, or null when none was.
     */
    protected function currentOrg(): ?int
    {
        try {
            return $this->tenantContext->getOrgId();
        } catch (Throwable) {
            return null;
        }
    }
}
