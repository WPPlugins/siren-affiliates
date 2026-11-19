<?php

namespace Siren\Engagements\Service\Listeners;

use Siren\Programs\Core\Interfaces\ProgramNameAudience;
use Siren\Programs\Core\Models\Program;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Programs\Core\Services\ProgramLabelService;
use Siren\Collaborators\Core\Services\CollaboratorLabelService;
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
    protected CollaboratorLabelService $collaboratorLabels;
    protected ProgramLabelService $programLabels;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        ProgramDatastore $programDatastore,
        CollaboratorLabelService $collaboratorLabels,
        ProgramLabelService $programLabels,
        protected ?ProgramNameAudience $audience = null
    ) {
        $this->collaboratorLabels = $collaboratorLabels;
        $this->programLabels = $programLabels;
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
            $collaborator = $collaboratorCache[$id];

            return $this->collaboratorLabels->label($collaborator instanceof Collaborator ? $collaborator : null, $id);
        });

        // Program names are for the people who manage programs (A164, A175).
        if ($this->audience !== null && !$this->audience->readsProgramNames()) {
            return;
        }

        $event->addResolver('programName', function (Engagement $e) use (&$programCache) {
            $id = $e->getProgramId();
            if (!isset($programCache[$id])) {
                try {
                    $programCache[$id] = $this->programDatastore->find($id);
                } catch (RecordNotFoundException $ex) {
                    $programCache[$id] = null;
                }
            }
            $program = $programCache[$id];

            return $this->programLabels->label($program instanceof Program ? $program : null, $id);
        });
    }
}
