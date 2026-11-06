<?php

namespace Siren\Coupons\Service\Executors;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Service\Services\CouponRebuild;
use Siren\Coupons\Service\Services\EarlierCouponUseQueue;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Utilities\Core\Models\UtilitiesAccess;

/**
 * Runs {@see CouponRebuild} one page per pass for one integration, keeping
 * its cursor in the job's payload and re-queueing itself until the store's
 * last coupon was read.
 *
 * These coupons were in the store before Siren read them, so earlier orders
 * may have used them, and the import of earlier uses may already have passed
 * those orders. The last page asks for one more pass
 * ({@see EarlierCouponUseQueue::restart()}). A failure there is logged and
 * never fails the read.
 */
class CouponRebuildJobExecutor implements JobExecutor
{
    public const TYPE = 'coupon_rebuild';

    public function __construct(
        protected CouponRebuild $rebuild,
        protected EarlierCouponUseQueue $earlierUses,
        protected LoggerStrategy $logger
    ) {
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

            return;
        }

        try {
            $this->earlierUses->restart();
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not queue the earlier coupon uses of the store\'s coupons.', ['error' => get_class($e)]);
        }
    }
}
