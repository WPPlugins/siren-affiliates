<?php

namespace Siren\Programs\Service\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Programs\Core\Models\MoneyBefore;
use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Programs\Core\Tasks\ReleaseRemovedMoneyFlips;

/**
 * Hands each collaborator a removal named to {@see MoneyFlips::after()} as
 * paid before, at most {@see MoneyFlips::BATCH} at a time. A removal can only
 * turn an answer from yes to no, so whoever now answers no has her claim
 * released, which does nothing when she has none, and whoever still answers
 * yes keeps it.
 *
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait. A release that runs twice releases nothing the second time.
 *
 * @implements CanHandleTask<ReleaseRemovedMoneyFlips>
 */
class HandleReleaseRemovedMoneyFlips implements CanHandleTask
{
    public function __construct(protected MoneyFlips $flips)
    {
    }

    /**
     * @param ReleaseRemovedMoneyFlips $task
     * @throws DatastoreErrorException
     */
    public function handle(Task $task): void
    {
        foreach (array_chunk($task->collaboratorIds, MoneyFlips::BATCH) as $batch) {
            $this->flips->after(MoneyBefore::answers(array_fill_keys($batch, true)));
        }
    }
}
