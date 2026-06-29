<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Payout;

class RegisterExtendedPayoutResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;

    public function __construct(CollaboratorDatastore $collaboratorDatastore)
    {
        $this->collaboratorDatastore = $collaboratorDatastore;
    }

    public function handle(Event $event): void
    {
        $collaboratorCache = [];

        $getCollaborator = function (Payout $p) use (&$collaboratorCache) {
            $id = $p->getCollaboratorId();
            if (!isset($collaboratorCache[$id])) {
                try {
                    $collaboratorCache[$id] = $this->collaboratorDatastore->find($id);
                } catch (RecordNotFoundException $e) {
                    $collaboratorCache[$id] = null;
                }
            }
            return $collaboratorCache[$id];
        };

        $event->addResolver('collaboratorName', function (Payout $p) use ($getCollaborator) {
            return $getCollaborator($p)?->getFullName();
        });

        $event->addResolver('collaboratorEmail', function (Payout $p) use ($getCollaborator) {
            return $getCollaborator($p)?->getEmail();
        });
    }
}
