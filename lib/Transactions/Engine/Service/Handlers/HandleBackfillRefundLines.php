<?php

namespace Siren\Transactions\Engine\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Transactions\Core\Exceptions\RefundHistoryNotConnectedException;
use Siren\Transactions\Core\Exceptions\RefundHistoryUnavailableException;
use Siren\Transactions\Core\Services\RefundLineBackfill;
use Siren\Transactions\Core\Tasks\BackfillRefundLines;

/**
 * Runs one page of {@see RefundLineBackfill}, and holds the next one until a
 * little later, so no request carries the whole store.
 *
 * Each run notes that it is alive, so Siren Cloud's boot leaves a live run
 * alone and starts one that died. When the platform cannot be read yet, as
 * early in a WordPress request, it tries again a minute later. With no
 * connection at all, as with no Stripe key saved, it parks and waits for
 * one to be saved instead of asking on a timer. When a saved connection is
 * refused, as with a Stripe key that cannot read refunds, it tries again
 * hours later. Neither marks anything done. A failed page, as when Stripe
 * does not answer, keeps its place and is tried again an hour later.
 * A failure is logged, never thrown. A platform that reads no order type,
 * as when its plugin is not active, ends the run without marking it done.
 *
 * @implements CanHandleTask<BackfillRefundLines>
 */
class HandleBackfillRefundLines implements CanHandleTask
{
    /** How long to wait before the next page. */
    public const NEXT_PAGE_SECONDS = 30;

    /** How long to wait for a platform that is not ready. */
    public const RETRY_SECONDS = 60;

    /** How long to wait after a page failed. */
    public const FAILURE_RETRY_SECONDS = 3600;

    /** How long to wait for a connection that does not allow reading. */
    public const UNAVAILABLE_RETRY_SECONDS = 21600;

    public function __construct(
        protected RefundLineBackfill $backfill,
        protected DelayedTaskStrategy $delayed,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param BackfillRefundLines $task
     */
    public function handle(Task $task): void
    {
        $this->backfill->beat();

        if (!$this->backfill->isReady()) {
            $this->later($task, self::RETRY_SECONDS);

            return;
        }

        try {
            $result = $this->backfill->run();
        } catch (RefundHistoryNotConnectedException $e) {
            // Nothing to ask on a timer. Saving a connection starts it again.
            $this->logger->info('Siren will fill in the refunds of earlier sales once a connection is saved.', [
                'reason' => $e->getMessage(),
            ]);
            $this->backfill->park();

            return;
        } catch (RefundHistoryUnavailableException $e) {
            $this->logger->info('Siren cannot read the refunds of earlier sales yet, so it will try again later.', [
                'reason' => $e->getMessage(),
            ]);
            $this->later($task, self::UNAVAILABLE_RETRY_SECONDS);

            return;
        } catch (\Throwable $e) {
            $this->logger->error('Siren could not fill in the refunds of earlier sales, so it will try again later.', [
                'error' => get_class($e),
                'reason' => $e->getMessage(),
            ]);
            $this->later($task, self::FAILURE_RETRY_SECONDS);

            return;
        }

        if ($result['refunds'] > 0 || $result['lineIds'] > 0 || $result['failed'] > 0) {
            $this->logger->info('Siren filled in the refunds of earlier sales.', $result);
        }

        if (!$result['done'] && !$result['idle']) {
            $this->later($task, self::NEXT_PAGE_SECONDS);
        }
    }

    protected function later(BackfillRefundLines $task, int $seconds): void
    {
        try {
            $this->delayed->dispatchAfter($task->next(), $seconds);
        } catch (TaskDispatchFailedException $e) {
            $this->logger->logException($e, 'The refunds of earlier sales could not be filled in later.');
        }
    }
}
