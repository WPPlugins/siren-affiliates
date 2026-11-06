<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Properties\Core\Events\MigratedCollaboratorCreated;
use Siren\Properties\Service\Services\MovedCollaboratorEmails;

/**
 * Records that the person behind a collaborator a store's migration created
 * is owed word of the move.
 *
 * Nothing goes out here. The copy that creates the record can run for hours
 * and can still fail, so the person hears only once the store has switched
 * over ({@see MovedCollaboratorEmails::sendDue()}). A record that lands after
 * the switch raises no event, so nobody owes it anything.
 *
 * @implements CanHandle<MigratedCollaboratorCreated>
 */
class OweMigratedCollaboratorsTheMoveEmail implements CanHandle
{
    public function __construct(
        protected MovedCollaboratorEmails $moveEmails,
        protected LoggerStrategy $logger,
    ) {
    }

    /** @param MigratedCollaboratorCreated $event */
    public function handle(Event $event): void
    {
        try {
            $this->moveEmails->owe($event->collaboratorId, $event->propertyId);
        } catch (\Throwable $e) {
            $this->logger->error('[moved-collaborator] Could not record the move email a collaborator is owed: ' . $e->getMessage(), ['collaboratorId' => $event->collaboratorId]);
        }
    }
}
