<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Obligations\Core\Services\RewardsEarnedBeforeActive;

/**
 * Cancels what a person who has never been active earned on their way in,
 * once a permanent delete or an erasure of them is done
 * ({@see RewardsEarnedBeforeActive::cancelOnDeletion()}).
 *
 * Their rewards would wait for an account that never comes. The deletion
 * guard does not count them as money owed, so the delete goes ahead, and
 * the rewards stay on record, as every reward of a deleted person does. The
 * cancel waits for {@see CollaboratorDeleted}, after the row is deleted or
 * erased, because WordPress runs the delete without a transaction: a
 * failure before that point leaves the person with their rewards as they
 * were, and a retry finishes both.
 *
 * A failure of the cancel itself is logged and never fails the delete,
 * which is done by then. The rewards it missed stay approved, and nothing
 * pays them, since their collaborator is gone.
 *
 * @implements CanHandle<CollaboratorDeleted>
 */
class CancelRewardsOfNeverActivePersonDeleted implements CanHandle
{
    public function __construct(
        protected RewardsEarnedBeforeActive $rewards,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->rewards->cancelOnDeletion($event->getCollaboratorId());
        } catch (\Throwable $e) {
            $this->logger->error("Could not cancel the rewards collaborator {$event->getCollaboratorId()} earned before they were active, after they were deleted: {$e->getMessage()}", ['exception' => $e]);
        }
    }
}
