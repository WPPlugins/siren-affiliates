<?php

namespace Siren\Engagements\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

class RegisterExtendedEngagementResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ProgramDatastore $programDatastore;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ProgramDatastore $programDatastore
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->programDatastore = $programDatastore;
    }

    public function handle(Event $event): void
    {
        $collaboratorCache = [];
        $programCache = [];

        $event->addResolver('collaboratorName', function (Engagement $e) use (&$collaboratorCache) {
            $id = $e->getCollaboratorId();
            if (!isset($collaboratorCache[$id])) {
                try {
                    $collaboratorCache[$id] = $this->collaboratorDatastore->find($id);
                } catch (RecordNotFoundException $ex) {
                    $collaboratorCache[$id] = null;
                }
            }
            return $collaboratorCache[$id]?->getFullName();
        });

        $event->addResolver('programName', function (Engagement $e) use (&$programCache) {
            $id = $e->getProgramId();
            if (!isset($programCache[$id])) {
                try {
                    $programCache[$id] = $this->programDatastore->find($id);
                } catch (RecordNotFoundException $ex) {
                    $programCache[$id] = null;
                }
            }
            return $programCache[$id]?->getName();
        });
    }
}
