<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskCreateFailedException;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Interfaces\DelayedTaskStrategy;

/**
 * Holds a task in Action Scheduler until its wait is over, then dispatches it
 * through the platform TaskStrategy.
 *
 * Action Scheduler stores a single action for the due time. When it runs,
 * {@see dispatchDue()} rebuilds the task and dispatches it, so the task's own
 * handlers run the way they always do. The stored payload is signed with the
 * site's secret, so a row edited in the database is not run.
 */
class ActionSchedulerDelayedTaskStrategy implements DelayedTaskStrategy
{
    /** The action Action Scheduler runs when a held task is due. */
    public const HOOK = 'siren_dispatch_delayed_task';

    /** The Action Scheduler group the held tasks are listed under. */
    public const GROUP = 'siren';

    public function __construct(
        protected TaskStrategy $tasks,
        protected SecretProvider $secrets,
        protected LoggerStrategy $logger,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function dispatchAfter(Task $task, int $delaySeconds): void
    {
        if (!function_exists('as_schedule_single_action')) {
            throw new TaskDispatchFailedException('Action Scheduler is not available.');
        }

        $payload = $task->toPayload();
        $signature = $this->sign(get_class($task), $payload);

        if ($signature === null) {
            throw new TaskDispatchFailedException('The task payload cannot be stored as JSON.');
        }

        as_schedule_single_action(
            time() + max(1, $delaySeconds),
            self::HOOK,
            [$payload, get_class($task), $signature],
            self::GROUP
        );
    }

    /**
     * Runs from Action Scheduler when a held task is due.
     *
     * @param array<mixed> $payload
     * @throws TaskDispatchFailedException When the queue refuses the task, so Action Scheduler marks the action failed.
     */
    public function dispatchDue(array $payload, string $taskClass, string $signature): void
    {
        if (!is_subclass_of($taskClass, Task::class)) {
            $this->logger->warning('A held task names a class that is not a task, so it was not run.', ['task' => $taskClass]);

            return;
        }

        $expected = $this->sign($taskClass, $payload);

        if ($expected === null || !hash_equals($expected, $signature)) {
            $this->logger->warning('A held task has an invalid signature, so it was not run.', ['task' => $taskClass]);

            return;
        }

        try {
            $task = $taskClass::fromPayload($payload);
        } catch (TaskCreateFailedException $e) {
            $this->logger->logException($e);

            return;
        }

        $this->tasks->dispatch($task);
    }

    /**
     * Whether the same task is already held, due no later than the given time.
     *
     * @param int $dueBy A Unix time.
     */
    public function isHeld(Task $task, int $dueBy): bool
    {
        if (!function_exists('as_get_scheduled_actions')) {
            return false;
        }

        $payload = $task->toPayload();
        $signature = $this->sign(get_class($task), $payload);

        if ($signature === null) {
            return false;
        }

        $held = as_get_scheduled_actions([
            'hook' => self::HOOK,
            'args' => [$payload, get_class($task), $signature],
            'group' => self::GROUP,
            'status' => 'pending',
            'date' => gmdate('Y-m-d H:i:s', $dueBy),
            'date_compare' => '<=',
            'per_page' => 1,
        ], 'ids');

        return is_array($held) && $held !== [];
    }

    /**
     * Registers the action that runs held tasks when they are due.
     */
    public function register(): void
    {
        if (!has_action(self::HOOK, [$this, 'dispatchDue'])) {
            add_action(self::HOOK, [$this, 'dispatchDue'], 10, 3);
        }
    }

    /**
     * @param array<mixed> $payload
     */
    protected function sign(string $taskClass, array $payload): ?string
    {
        $json = wp_json_encode($payload);

        if ($json === false) {
            return null;
        }

        return hash_hmac('sha256', $taskClass . '|' . $json, $this->secrets->getSecret());
    }
}
