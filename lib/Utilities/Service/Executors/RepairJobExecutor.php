<?php

namespace Siren\Utilities\Service\Executors;

use Siren\Utilities\Service\Services\RepairActionService;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;

/**
 * Generic executor that runs one {@see \Siren\Utilities\Core\Interfaces\RepairAction}
 * asynchronously through the Jobs framework. The repair id is stored
 * in {@see Job::getSubtype()} at enqueue time so the "already running?"
 * guard in {@see \Siren\Jobs\Service\Services\JobService::hasLiveJobOfType()}
 * can block simultaneous runs of the same repair per tenant.
 *
 * Repair args (the user-supplied inputs declared by the action's
 * {@see \Siren\Utilities\Core\Interfaces\RepairAction::getArgs()}) ride
 * along on {@see Job::getPayload()} under the `args` key — opaque to
 * the framework.
 *
 * Repairs today are single-pass: {@see RepairAction::run()} returns a
 * message or throws. The executor stashes the message on Job::result
 * under `message` and returns; framework marks the job complete. A
 * throw propagates out of execute() so the framework marks it failed
 * with the exception message. Long-running repairs that grow progress
 * reporting in the future can update JobContext directly; no change
 * to this executor is needed.
 */
class RepairJobExecutor implements JobExecutor
{
    public const TYPE = 'repair';

    public function __construct(private readonly RepairActionService $repairs)
    {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return \Siren\Utilities\Core\Models\UtilitiesAccess::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        $repairId = $job->getSubtype();
        if ($repairId === null || $repairId === '') {
            throw new \RuntimeException('Repair job is missing a subtype (repair id).');
        }

        $action = $this->repairs->find($repairId);
        if ($action === null) {
            throw new \RuntimeException(\esc_html(sprintf('Unknown repair action "%s".', $repairId)));
        }

        // The API refuses these before queueing. A job that reached the queue
        // another way is refused here too, so it never runs.
        if (!$this->repairs->isAllowed($repairId)) {
            throw new \RuntimeException(\esc_html(sprintf('Repair "%s" cannot be run on this platform.', $repairId)));
        }

        $payload = $job->getPayload();
        /** @var array<string, mixed> $args */
        $args = is_array($payload['args'] ?? null) ? $payload['args'] : [];

        // The action is the long step. Reporting before it keeps the job's claim
        // fresh when it starts. An action that runs long reports as it goes, at
        // least once per half lease (15 minutes), so the claim is renewed.
        $context->updateProgress($job->getProgress() + [
            JobContext::KEY_TOTAL => $job->getTotalItems(),
            JobContext::KEY_PROCESSED => $job->getProcessedItems(),
            JobContext::KEY_FAILED => $job->getFailedItems(),
        ]);

        $message = $action->run($args, $context);

        $context->mergeResult([
            'repairId' => $repairId,
            'message' => $message,
        ]);
    }
}
