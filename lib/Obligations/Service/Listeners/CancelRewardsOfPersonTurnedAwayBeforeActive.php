<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Collaborators\Core\Events\CollaboratorStatusWritten;
use Siren\Collaborators\Core\Services\CollaboratorActiveHistory;
use Siren\Core\Services\MovingIn;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Obligations\Core\Services\RewardsEarnedBeforeActive;
use Siren\Obligations\Service\Executors\CancelRewardsEarnedBeforeActiveJobExecutor;

/**
 * Cancels what a person earned on their way in once they are turned away
 * without ever having been active ({@see RewardsEarnedBeforeActive}).
 *
 * Turning a person away is a write that moves them from a status on their
 * way in (`unvalidated`, `pending`, `invited`) to `inactive` or `rejected`,
 * or from `inactive` to `rejected`, as when a manager rejects a never active
 * person restored from the trash: a declined application, a manager's edit,
 * a bulk action or the API. Every such write raises
 * {@see CollaboratorStatusWritten} with where the person came from. A
 * restore from the trash moves a person from the trash to `inactive`, so it
 * cancels nothing.
 *
 * It records the decision first ({@see CollaboratorActiveHistory::rememberTurnedAway()}),
 * which the payout check reads, then checks the person, and only for one
 * never active does it queue the job that cancels their rewards, page by
 * page. A write made by a move from a store cancels nothing. A failure is
 * logged and never fails the write that raised it.
 *
 * @implements CanHandle<Event>
 */
class CancelRewardsOfPersonTurnedAwayBeforeActive implements CanHandle
{
    public function __construct(
        protected RewardsEarnedBeforeActive $rewards,
        protected CollaboratorActiveHistory $history,
        protected JobService $jobs,
        protected TaskStrategy $tasks,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        $collaboratorId = CollaboratorActiveHistory::turnedAway($event);

        if ($collaboratorId === null || MovingIn::isRunning()) {
            return;
        }

        try {
            // Recorded here as well as by the Collaborators listener, so the
            // job finds it whichever listener runs first.
            $this->history->rememberTurnedAway($collaboratorId);

            if (!$this->rewards->isTurnedAwayBeforeEverActive($collaboratorId)) {
                return;
            }

            $job = $this->jobs->enqueue(CancelRewardsEarnedBeforeActiveJobExecutor::TYPE, ['collaboratorId' => $collaboratorId, 'afterId' => 0]);
            $this->tasks->dispatch(new JobTask($job->getJobId()));
        } catch (\Throwable $e) {
            $this->logger->error("Could not cancel the rewards collaborator {$collaboratorId} earned before they were active: {$e->getMessage()}", ['exception' => $e]);
        }
    }
}
