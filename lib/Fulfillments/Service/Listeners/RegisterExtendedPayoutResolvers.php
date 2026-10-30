<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Collaborators\Core\Services\CollaboratorLabelService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Services\OwnerScopeService;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Payout;

class RegisterExtendedPayoutResolvers implements CanHandle
{
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CurrentUserResolverStrategy $currentUser;
    protected OwnerScopeService $ownerScope;
    protected CollaboratorLabelService $collaboratorLabels;

    public function __construct(
        CollaboratorDatastore $collaboratorDatastore,
        CurrentUserResolverStrategy $currentUser,
        OwnerScopeService $ownerScope,
        CollaboratorLabelService $collaboratorLabels
    ) {
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->currentUser = $currentUser;
        $this->ownerScope = $ownerScope;
        $this->collaboratorLabels = $collaboratorLabels;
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
            // A trashed collaborator keeps the name with a marker. A deleted
            // one has no name, which the screens show as "Deleted collaborator".
            return $this->collaboratorLabels->label($getCollaborator($p), $p->getCollaboratorId());
        });

        $event->addResolver('collaboratorEmail', function (Payout $p) use ($getCollaborator) {
            return $getCollaborator($p)?->getEmail();
        });

        // The provider's reason names the org's own payout account ("invalid
        // API key", "insufficient funds"), so only a session that sees the
        // whole org reads it. A collaborator reading their own payout gets
        // the 'failed' status and the date, and null here.
        $canReadReason = null;
        /** @var PayoutResolverRegistryInitiated $event */
        $event->addResolver('failureReason', function (Payout $p) use (&$canReadReason) {
            if ($canReadReason === null) {
                $user = $this->currentUser->getCurrentUser();
                $canReadReason = $user !== null && $this->ownerScope->isOrgWide($user);
            }

            return $canReadReason ? $p->getFailureReason() : null;
        });
    }
}
