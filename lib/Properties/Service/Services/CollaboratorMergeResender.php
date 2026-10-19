<?php

namespace Siren\Properties\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;
use Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;

/**
 * Sends a person a new merge confirmation link, so a store's record that
 * waits to merge never gets stuck: an org admin resends it, and a person who
 * follows a link that ran out gets a new one.
 *
 * The link always goes to the address of the collaborator the record waits
 * to merge into, as it stands now, so only that person can confirm.
 */
class CollaboratorMergeResender
{
    public function __construct(
        protected ConnectedSiteOwnership $ownership,
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorMergeConfirmationSender $sender,
        protected PropertyContextProvider $properties,
    ) {
    }

    /**
     * @throws RecordNotFoundException When the record waits for no merge.
     * @throws DatastoreErrorException
     */
    public function resend(int $storeCollaboratorId): InviteOutcome
    {
        return $this->properties->withUnrestrictedReads(function () use ($storeCollaboratorId): InviteOutcome {
            $pending = $this->ownership->pendingMerge($storeCollaboratorId);
            $intoId = $pending?->getMergeInto();

            if ($pending === null || $intoId === null) {
                throw new RecordNotFoundException('This collaborator waits for no merge.');
            }

            $into = $this->collaborators->find($intoId);

            if (!$into instanceof Collaborator) {
                throw new RecordNotFoundException('The collaborator to merge into is gone.');
            }

            return $this->sender->send($into, $storeCollaboratorId, $pending->getPropertyId());
        });
    }
}
