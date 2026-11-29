<?php

namespace Siren\Programs\Service\Handlers;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Programs\Core\Tasks\SweepMoneyFlips;

/**
 * Runs one round of {@see MoneyFlips::sweep()} for the org the task was
 * queued in, and queues the next round when work is still due.
 *
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait. Nothing here catches an error to hide it.
 *
 * @implements CanHandleTask<SweepMoneyFlips>
 */
class HandleSweepMoneyFlips implements CanHandleTask
{
    public function __construct(protected MoneyFlips $flips)
    {
    }

    /**
     * @param SweepMoneyFlips $task
     */
    public function handle(Task $task): void
    {
        if ($this->flips->sweep()) {
            $this->flips->queueSweep();
        }
    }
}
