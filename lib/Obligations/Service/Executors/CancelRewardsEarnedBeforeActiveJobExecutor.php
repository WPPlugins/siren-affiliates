<?php

namespace Siren\Obligations\Service\Executors;

use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Interfaces\JobExecutor;
use Siren\Jobs\Core\Models\Job;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\RewardsEarnedBeforeActive;

/**
 * Cancels, page by page, the rewards a person earned on their way in, once
 * they were turned away before ever being active
 * ({@see RewardsEarnedBeforeActive::cancelPage()}).
 *
 * The payload carries the collaborator and the last reward read. Each pass
 * reads one page and continues with the next, so a person with a thousand
 * rewards is done in several short passes. Each pass checks the person
 * again, so one made active in between keeps the rest. A repeat changes
 * nothing, since a cancelled reward is no longer one it cancels.
 */
class CancelRewardsEarnedBeforeActiveJobExecutor implements JobExecutor
{
    public const TYPE = 'cancel_rewards_earned_before_active';

    public function __construct(protected readonly RewardsEarnedBeforeActive $rewards)
    {
    }

    public static function getType(): string
    {
        return self::TYPE;
    }

    public static function getAccessClass(): string
    {
        return Obligation::class;
    }

    public function execute(Job $job, JobContext $context): void
    {
        $payload = $job->getPayload();
        $collaboratorId = (int) ($payload['collaboratorId'] ?? 0);
        $afterId = (int) ($payload['afterId'] ?? 0);

        if ($collaboratorId <= 0) {
            return;
        }

        $next = $this->rewards->cancelPage($collaboratorId, $afterId);

        if ($next !== null) {
            $context->continueAs(['collaboratorId' => $collaboratorId, 'afterId' => $next]);
        }
    }
}
