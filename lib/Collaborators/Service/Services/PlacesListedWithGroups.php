<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Services\MembershipLedger;
use Siren\Collaborators\Core\Services\PlacesGivenOtherwise;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Core\Services\CurrentMemberId;

/**
 * Adds the programs and distributors a collaborator create or edit listed,
 * that the person was not in, once the same request's groups are applied.
 *
 * A request that does not set `ownPlacesOnly` adds no place the person is
 * already in another way, such as through a collaborator group. When it also
 * sends `groups`, the program and distributor listeners cannot tell that
 * yet, since the group listener runs after them. So they hand those places
 * to the event ({@see CollaboratorActionEvent::deferAdd()}), and the route
 * calls this once every listener has run. A place the groups the request
 * leaves the person in give them is not added. Every other one is added in
 * the signed-in member's name and recorded on the event, so the route
 * announces it with the rest.
 *
 * A failed read or write is logged at error and answers 500, as the
 * listeners' own failures do.
 */
class PlacesListedWithGroups
{
    public function __construct(
        protected MembershipLedger $ledger,
        protected PlacesGivenOtherwise $givenOtherwise,
        protected LoggerStrategy $logger,
        protected ?CurrentMemberId $member = null
    ) {
    }

    /**
     * @throws RestException When a place could not be read or added.
     */
    public function settle(?CollaboratorActionEvent $event): void
    {
        if ($event === null) {
            return;
        }

        $byType = [];
        foreach ($event->getDeferredAdds() as $place) {
            $byType[$place->type][] = $place->id;
        }

        if ($byType === []) {
            return;
        }

        $collaboratorId = $event->getCollaboratorId();
        $cause = MembershipCause::person($this->member?->get());
        $place = null;

        try {
            foreach ($byType as $type => $placeIds) {
                foreach ($this->givenOtherwise->notGivenOtherwise($collaboratorId, $type, $placeIds) as $placeId) {
                    $place = new MembershipPlace($type, $placeId);
                    $event->recordChange($this->ledger->add($place, [$collaboratorId], $cause));
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not save the places the collaborator\'s request listed.', [
                'placeType' => $place?->type,
                'placeId' => $place?->id,
                'collaboratorIds' => [$collaboratorId],
            ], LoggerLevel::Error);

            throw new RestException('Something went wrong when binding the collaborator\'s places.', [], 500);
        }
    }
}
