<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Services\InvitationStates;

/**
 * Adds the `invitation` field to collaborators: where an invited person's
 * invitation stands, so the list can say it waits for the merchant's email
 * confirmation, was sent, or expired ({@see InvitationStates}). It is null
 * for everyone who is not invited.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterInvitationStateResolver implements CanHandle
{
    public function __construct(protected InvitationStates $states, protected LoggerStrategy $logger)
    {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        // A read that fails leaves the field empty rather than failing the list.
        $event->addResolver('invitation', function (Collaborator $collaborator): ?array {
            try {
                return $this->states->of($collaborator);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e, 'Where an invitation stands could not be read.');

                return null;
            }
        });
    }
}
