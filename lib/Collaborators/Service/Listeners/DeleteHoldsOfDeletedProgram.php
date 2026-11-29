<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Interfaces\MembershipHistoryDeletion;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Programs\Core\Events\ProgramDeleted;

/**
 * Deletes every hold at a program as it is permanently deleted, open and
 * ended, through `MembershipHistoryDeletion::deleteForPlace()`, as main deletes
 * the program's membership rows with it. Deleting a program is not a leave,
 * so it ends no hold and announces nothing.
 *
 * It runs after the program and its rows are gone. A failed delete is passed
 * to logException at LoggerLevel::Error with the context keys placeType and
 * placeId, and nothing is rethrown, as main's other program cleanups log and
 * go on. On a site that reads its records from Siren Cloud the hold store
 * keeps nothing, so this deletes nothing.
 *
 * @implements CanHandle<ProgramDeleted>
 */
class DeleteHoldsOfDeletedProgram implements CanHandle
{
    public function __construct(
        protected MembershipHistoryDeletion $holds,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ProgramDeleted $event
     */
    public function handle(Event $event): void
    {
        $place = MembershipPlace::program($event->getProgramId());

        try {
            $this->holds->deleteForPlace($place);
        } catch (DatastoreErrorException $e) {
            // The program is gone already, so the delete goes on. Holds left
            // at it name a place that no longer exists and change nothing.
            $this->logger->logException(
                $e,
                'The membership history of a deleted program could not be deleted, so its holds stay.',
                ['placeType' => $place->type, 'placeId' => $place->id],
                LoggerLevel::Error
            );
        }
    }
}
