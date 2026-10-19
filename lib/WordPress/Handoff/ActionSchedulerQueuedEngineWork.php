<?php

namespace Siren\WordPress\Handoff;

use Siren\Core\Interfaces\EngineTask;
use Siren\Core\Interfaces\QueuedEngineWork;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Services\JobService;

/**
 * The engine work a WordPress store queued and hasn't finished: Action
 * Scheduler actions that carry a task marked {@see EngineTask}, due now or
 * held for later, whatever the Siren Cloud connector held for the edition
 * ({@see HELD_FOR_EDITION_GROUP}), and Siren jobs still queued or running,
 * such as settling the store credit a sale spent.
 *
 * A migration run is not engine work: the Siren Cloud connector runs it
 * itself. Nor is a recipe import or a repair, which the merchant starts as a
 * tool. Their batches run as actions, and while the connector sets one
 * aside for the edition it counts like any other. A job that has not moved for {@see STUCK_SECONDS} died with the
 * process that ran it, and nothing will finish it, so it is not waited for.
 * The limit is a day because the database and PHP may keep time in
 * different zones, and a job must never be passed over while it still runs.
 */
class ActionSchedulerQueuedEngineWork implements QueuedEngineWork
{
    /** The group PHPNomad's task strategy queues tasks in. */
    public const TASK_GROUP = 'phpnomad';

    /** The hook and group Siren holds a task in until it is due. */
    public const HELD_HOOK = 'siren_dispatch_delayed_task';
    public const HELD_GROUP = 'siren';

    /**
     * The group the Siren Cloud connector moves work to that it may not run
     * before cutover, for the edition to run when the store goes back to it.
     * Everything in it counts, whatever it is.
     */
    public const HELD_FOR_EDITION_GROUP = 'siren-held-for-edition';

    /** The most actions one read takes. */
    public const PAGE = 500;

    /** How many reads one look takes at most. More than that counts as "not yet". */
    public const MAX_PAGES = 20;

    /** A job that sat still this long is not waited for. */
    public const STUCK_SECONDS = 86400;

    /** Jobs the Siren Cloud connector runs itself. */
    public const CONNECTOR_JOBS = ['migration_export', 'move_to_cloud'];

    /** Tools the merchant starts, which are not engine work. */
    public const MERCHANT_JOBS = ['recipe_import', 'repair'];

    public function __construct(protected JobService $jobs)
    {
    }

    public function pending(): int
    {
        return $this->queuedTasks() + $this->liveJobs();
    }

    /**
     * Actions due now or held for later whose task is engine work.
     */
    protected function queuedTasks(): int
    {
        if (!function_exists('as_get_scheduled_actions')) {
            return 0;
        }

        // Before Action Scheduler sets up its store, the queue can't be
        // read, so it counts as not empty yet.
        if (class_exists('ActionScheduler') && !\ActionScheduler::is_initialized()) {
            return 1;
        }

        $count = 0;

        foreach (['pending', 'in-progress'] as $status) {
            $count += $this->engineTasksIn(['group' => self::TASK_GROUP, 'status' => $status]);
            $count += $this->engineTasksIn(['hook' => self::HELD_HOOK, 'group' => self::HELD_GROUP, 'status' => $status]);
            $count += $this->allIn(['group' => self::HELD_FOR_EDITION_GROUP, 'status' => $status]);
        }

        return $count;
    }

    /**
     * Counts the engine tasks a query finds, a page at a time, so a queue
     * full of other work still counts as empty once no engine task is left.
     *
     * @param array<string, string> $query
     */
    protected function engineTasksIn(array $query): int
    {
        if (!function_exists('as_get_scheduled_actions')) {
            return 0;
        }

        $count = 0;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $actions = (array) as_get_scheduled_actions($query + ['per_page' => self::PAGE, 'offset' => $page * self::PAGE, 'orderby' => 'action_id', 'order' => 'ASC']);

            foreach ($actions as $action) {
                $args = is_object($action) && method_exists($action, 'get_args') ? $action->get_args() : [];
                $taskClass = $args[1] ?? null;

                if (is_string($taskClass) && is_a($taskClass, EngineTask::class, true)) {
                    $count++;
                }
            }

            if (count($actions) < self::PAGE) {
                return $count;
            }
        }

        // Read as far as one look goes, and more may wait.
        return max($count, 1);
    }

    /**
     * @param array<string, string> $query
     */
    protected function allIn(array $query): int
    {
        if (!function_exists('as_get_scheduled_actions')) {
            return 0;
        }

        return count((array) as_get_scheduled_actions($query + ['per_page' => self::PAGE, 'orderby' => 'none'], 'ids'));
    }

    /**
     * Jobs still queued or running, other than the connector's own and the
     * merchant's tools.
     */
    protected function liveJobs(): int
    {
        $count = 0;
        $now = time();

        foreach ($this->jobs->listRecent(null, [Job::STATUS_QUEUED, Job::STATUS_RUNNING], 50) as $job) {
            if (in_array($job->getType(), self::CONNECTOR_JOBS, true) || in_array($job->getType(), self::MERCHANT_JOBS, true)) {
                continue;
            }

            if ($now - $job->getModifiedDate()->getTimestamp() >= self::STUCK_SECONDS) {
                continue;
            }

            $count++;
        }

        return $count;
    }
}
