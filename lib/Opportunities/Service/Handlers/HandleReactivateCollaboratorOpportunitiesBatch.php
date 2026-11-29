<?php

namespace Siren\Opportunities\Service\Handlers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Opportunities\Core\Tasks\ReactivateCollaboratorOpportunitiesBatch;
use Siren\Opportunities\Service\Services\CollaboratorReactivation;
use Throwable;

/**
 * Runs one batch of {@see CollaboratorReactivation}.
 *
 * A row that fails is the service's to log and count. A batch that cannot
 * run at all, such as when the invalid opportunities cannot be read, is
 * logged by its error class, never thrown, and counts as a failed pass, so
 * the next pass is queued an hour later and the job stops after its last
 * try.
 *
 * @implements CanHandleTask<ReactivateCollaboratorOpportunitiesBatch>
 */
class HandleReactivateCollaboratorOpportunitiesBatch implements CanHandleTask
{
    /** How long a failed pass waits before the next one. */
    public const FAILURE_RETRY_SECONDS = CollaboratorReactivation::FAILURE_RETRY_SECONDS;

    public function __construct(
        protected CollaboratorReactivation $reactivation,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ReactivateCollaboratorOpportunitiesBatch $task
     */
    public function handle(Task $task): void
    {
        try {
            $this->reactivation->runBatch();
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not run a batch of setting back the opportunities that signing in as a collaborator had set aside, so it will try again later.', [
                'error' => get_class($e),
            ]);
            $this->failPass();
        }
    }

    protected function failPass(): void
    {
        try {
            $this->reactivation->failPass();
        } catch (Throwable $e) {
            // The daily check queues the job again (see
            // CollaboratorReactivation::resumeIfStalled()).
            $this->logger->error('Siren could not queue setting back the opportunities that signing in as a collaborator had set aside.', [
                'error' => get_class($e),
            ]);
        }
    }
}
