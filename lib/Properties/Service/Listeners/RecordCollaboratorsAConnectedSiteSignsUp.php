<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Properties\Core\Interfaces\ActsForConnectedSite;
use Siren\Properties\Core\Models\StoreCollaborator;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;

/**
 * Records that a connected site signed a collaborator up, so the collaborator
 * belongs to that site from the moment it exists, before any enrollment.
 *
 * Runs on the create's own action event, inside the create's unit of work,
 * so the collaborator and the record land together.
 *
 * @implements CanHandle<CollaboratorActionEvent>
 * @see ConnectedSiteOwnership
 */
class RecordCollaboratorsAConnectedSiteSignsUp implements CanHandle
{
    public function __construct(
        protected ConnectedSiteOwnership $ownership,
        protected CurrentUserResolverStrategy $users,
    )
    {
    }

    /**
     * @param CollaboratorActionEvent $event
     * @throws DatastoreErrorException
     */
    public function handle(Event $event): void
    {
        if ($event->getAction() !== ActionTypes::Create) {
            return;
        }

        $site = $this->users->getCurrentUser();
        $propertyId = $site instanceof ActsForConnectedSite ? $site->getPropertyId() : null;
        $collaboratorId = $event->getCollaboratorId();

        if ($propertyId === null || $collaboratorId < 1) {
            return;
        }

        $this->ownership->markCollaborator($propertyId, $collaboratorId, StoreCollaborator::SOURCE_SIGNUP);
    }
}
