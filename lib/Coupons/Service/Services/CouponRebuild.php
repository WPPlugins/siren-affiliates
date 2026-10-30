<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Commerce\Events\CouponsImported;
use Siren\Coupons\Core\Interfaces\HasCouponRecords;
use Siren\Coupons\Service\Executors\CouponRebuildJobExecutor;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;

/**
 * Reads the coupons each active integration's store already holds, a page
 * at a time, and announces each page as {@see CouponsImported}, so the same
 * listener that records single changes records them all. It runs in a
 * background job, on the merchant's own server, during the upgrade that adds
 * coupon records. It's maintenance, never a lookup.
 */
class CouponRebuild
{
    /** How many coupons one page holds. */
    public const PAGE_SIZE = 100;

    public function __construct(
        protected ExtensionRegistryService $extensions,
        protected EventStrategy $events,
        protected JobService $jobs,
        protected TaskStrategy $tasks
    ) {
    }

    /**
     * Queues one rebuild for each active integration that can list its
     * coupons, unless one is already queued or running. Returns the
     * integrations queued.
     *
     * @return list<string>
     * @throws DatastoreErrorException
     */
    public function start(): array
    {
        $queued = [];

        foreach ($this->sources() as $integration => $source) {
            if ($this->jobs->hasLiveJobOfType(CouponRebuildJobExecutor::TYPE, $integration)) {
                continue;
            }

            $job = $this->jobs->enqueue(CouponRebuildJobExecutor::TYPE, ['integration' => $integration, 'cursor' => 0], $integration);
            $this->tasks->dispatch(new JobTask($job->getJobId()));
            $queued[] = $integration;
        }

        return $queued;
    }

    /**
     * Announces one page of an integration's coupons from the offset, and
     * returns the offset of the next page, or null when this was the last.
     *
     * @param int<0, max> $offset
     * @param int<1, max> $pageSize
     */
    public function runPage(string $integration, int $offset, int $pageSize = self::PAGE_SIZE): ?int
    {
        $source = $this->sources()[$integration] ?? null;

        if ($source === null) {
            return null;
        }

        $coupons = $source->listCoupons($offset, $pageSize);

        if ($coupons !== []) {
            $this->events->broadcast(new CouponsImported($integration, $coupons));
        }

        return count($coupons) < $pageSize ? null : $offset + count($coupons);
    }

    /**
     * The active integrations that can list their coupons, by integration id.
     *
     * @return array<string, HasCouponRecords>
     */
    public function sources(): array
    {
        $sources = [];

        foreach ($this->extensions->getExtensions() as $extension) {
            if ($extension instanceof HasCouponRecords && $extension->getIsActive()) {
                $sources[$extension->getCouponIntegration()] = $extension;
            }
        }

        return $sources;
    }
}
