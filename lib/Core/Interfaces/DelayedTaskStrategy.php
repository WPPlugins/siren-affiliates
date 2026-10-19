<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Dispatches a task through the platform's task queue after a wait.
 *
 * {@see \PHPNomad\Tasks\Interfaces\TaskStrategy} runs a task as soon as the
 * queue gets to it. A retry with backoff needs the queue to hold the task
 * until its time comes, without a worker sleeping on it. When the wait is
 * over, the task is dispatched through the TaskStrategy as usual, so its
 * handlers run the way they always do.
 */
interface DelayedTaskStrategy
{
    /**
     * Queues the task to be dispatched once the delay has passed.
     *
     * @param int $delaySeconds How long to wait, at least one second.
     * @throws TaskDispatchFailedException When the platform has no queue that can hold the task.
     */
    public function dispatchAfter(Task $task, int $delaySeconds): void;
}
