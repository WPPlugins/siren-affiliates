<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Handlers\JobTaskHandler;
use Siren\Jobs\Service\Services\PolledPass;

/**
 * Runs a job's task in the request that dispatches it, through the same
 * {@see JobTaskHandler} Action Scheduler calls. Only
 * {@see \Siren\WordPress\Integration\Listeners\RunPolledJobNow} uses it, for
 * one pass of a job a screen is polling. Every other task still goes to
 * Action Scheduler, and anything the pass dispatches, such as its next
 * pass, goes there too. The pass runs as a {@see PolledPass}, so its
 * executor keeps it short.
 */
class JobPassHere implements TaskStrategy
{
    public function __construct(protected JobTaskHandler $handler, protected PolledPass $polled)
    {
    }

    public function dispatch(object $task): void
    {
        if ($task instanceof JobTask) {
            $this->polled->run(fn() => $this->handler->handle($task));
        }
    }

    public function attach(string $taskClass, callable $handler): void
    {
        // It runs job tasks only, with the handler it was built with.
    }
}
