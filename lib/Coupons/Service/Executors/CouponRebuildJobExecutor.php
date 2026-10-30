<?php

namespace Siren\Coupons\Service\Executors;

use Siren\Coupons\Service\Services\CouponRebuild;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Utilities\Core\Models\UtilitiesAccess;

/**
 * Runs {@see CouponRebuild} one page per pass for one integration, keeping
 * its cursor in the job's payload and re-queueing itself until the store's
 * last coupon was read.
 */
class CouponRebuildJobExecutor implements JobExecutor
{
    public const TYPE = 'coupon_rebuild';

    public function __construct(protected CouponRebuild $rebuild)
    {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return UtilitiesAccess::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        $payload = $job->getPayload();
        $integration = (string) ($payload['integration'] ?? '');
        $next = $this->rebuild->runPage($integration, max(0, (int) ($payload['cursor'] ?? 0)));

        if ($next !== null) {
            $context->continueAs(['integration' => $integration, 'cursor' => $next]);
        }
    }
}
