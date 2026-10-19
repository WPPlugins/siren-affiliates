<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorInviteSender;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Properties\Core\Events\MigratedCollaboratorCreated;
use Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Tells the person behind a collaborator a store's migration created.
 *
 *  - A new active collaborator gets Cloud's collaborator invite, to activate
 *    their account. Until they do, Siren Cloud shows them nothing. A pending
 *    or inactive one is left to the store, as an applicant would be.
 *  - A record that waits to merge into a collaborator the person already is
 *    sends that collaborator's address a request to confirm. The record
 *    carries no address of its own until then.
 *
 * Nothing is linked to an account or merged here. Only the person does
 * that, from the email.
 *
 * @implements CanHandle<MigratedCollaboratorCreated>
 */
class TellMigratedCollaborators implements CanHandle
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorInviteSender $invites,
        protected CollaboratorMergeConfirmationSender $merges,
        protected PropertyContextProvider $properties,
        protected LoggerStrategy $logger,
    ) {
    }

    /** @param MigratedCollaboratorCreated $event */
    public function handle(Event $event): void
    {
        try {
            $outcome = $this->properties->withUnrestrictedReads(function () use ($event) {
                if ($event->mergeInto !== null) {
                    $into = $this->collaborators->find($event->mergeInto);

                    return $into instanceof Collaborator ? $this->merges->send($into, $event->collaboratorId, $event->propertyId) : null;
                }

                $collaborator = $this->collaborators->find($event->collaboratorId);

                if (!$collaborator instanceof Collaborator || $collaborator->getStatus() !== 'active') {
                    return null;
                }

                return $this->invites->send($collaborator);
            });
        } catch (\Throwable $e) {
            $this->logger->error('A migrated collaborator was not told about Siren Cloud: ' . $e->getMessage(), ['collaboratorId' => $event->collaboratorId]);

            return;
        }

        if ($outcome !== null && $outcome->hasFailed()) {
            $this->logger->error('A migrated collaborator was not told about Siren Cloud: ' . (string) $outcome->getReason(), ['collaboratorId' => $event->collaboratorId]);
        }
    }
}
