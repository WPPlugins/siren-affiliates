<?php

namespace Siren\Coupons\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Coupons\Core\Interfaces\SaleCouponCodes;
use Siren\Coupons\Core\Tasks\ImportEarlierSaleCouponUses;
use Siren\Coupons\Service\Services\EarlierCouponUseQueue;
use Siren\Coupons\Service\Services\SaleCouponUseImport;

/**
 * Runs {@see SaleCouponUseImport} once the store can read its orders, a
 * batch at a time, until every earlier sale was read.
 *
 * When the store isn't ready yet, as early in a request, it asks again a
 * minute later. When a batch leaves sales to read, the next one is queued
 * straight away. A failure is logged by its error class, never thrown, and
 * the next batch is queued an hour later, starting where the import stopped.
 * Each next run goes through {@see EarlierCouponUseQueue}, which keeps one
 * waiting at a time.
 *
 * @implements CanHandleTask<ImportEarlierSaleCouponUses>
 */
class HandleImportEarlierSaleCouponUses implements CanHandleTask
{
    /** How long to wait for the store before asking again. */
    public const RETRY_SECONDS = 60;

    /** How long to wait after a failed batch. */
    public const FAILURE_RETRY_SECONDS = 3600;

    public function __construct(
        protected SaleCouponCodes $codes,
        protected SaleCouponUseImport $import,
        protected EarlierCouponUseQueue $queue,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ImportEarlierSaleCouponUses $task
     */
    public function handle(Task $task): void
    {
        try {
            if ($this->import->isDone()) {
                return;
            }

            $this->queue->started();

            if (!$this->codes->isReady()) {
                $this->queue->queue(self::RETRY_SECONDS);

                return;
            }

            if (!$this->import->run()) {
                $this->queue->queue();
            }
        } catch (\Throwable $e) {
            $this->logger->error('The coupon uses of earlier sales could not be brought over, so Siren will try again later.', [
                'error' => get_class($e),
            ]);
            $this->retryLater();
        }
    }

    protected function retryLater(): void
    {
        try {
            $this->queue->queue(self::FAILURE_RETRY_SECONDS);
        } catch (\Throwable $e) {
            // The daily check queues the import again (see
            // EarlierCouponUseQueue::resumeIfStalled()).
            $this->logger->error('The coupon uses of earlier sales could not be queued again.', [
                'error' => get_class($e),
            ]);
        }
    }
}
