<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\PlacesStillGivenRequested;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService;

/**
 * Which programs and distributors a collaborator is in by a path other than
 * their own row, such as a collaborator group. It is the one reading of that
 * question, which {@see CollaboratorLeaves} uses for what a person really
 * left and the enroller engine uses for what a person really gained.
 *
 * - A program counts when
 *   {@see ProgramEligibilityResolverProviderService::getProgramIdsEligibleWithoutDirectBinding()}
 *   names it, which leaves their own row out.
 * - A distributor counts when the Distributions domain marks it on one
 *   {@see PlacesStillGivenRequested} of type MembershipPlace::DISTRIBUTOR.
 *   That answer counts their own row too, so ask only about distributors
 *   they have no own row at: after the row was deleted, or before it is
 *   written. A build without the domain marks nothing.
 * - A collaborator group never counts. Nothing else gives one.
 *
 * It reads nothing when no program, and asks nothing when no distributor, is
 * asked about. A read that fails throws, and the caller decides.
 */
class PlacesGivenOtherwise
{
    public function __construct(
        protected ProgramEligibilityResolverProviderService $eligibility,
        protected EventStrategy $events
    ) {
    }

    /**
     * The places of the type the collaborator is not in by another path, in
     * the order given.
     *
     * @param string $type One of the MembershipPlace types.
     * @param list<int> $placeIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function notGivenOtherwise(int $collaboratorId, string $type, array $placeIds): array
    {
        $given = $this->givenOtherwise($collaboratorId, $type, $placeIds);

        return array_values(array_filter($placeIds, static fn(int $placeId): bool => !in_array($placeId, $given, true)));
    }

    /**
     * The places of the type the collaborator is in by another path, in the
     * order given.
     *
     * @param string $type One of the MembershipPlace types.
     * @param list<int> $placeIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function givenOtherwise(int $collaboratorId, string $type, array $placeIds): array
    {
        if ($placeIds === []) {
            return [];
        }

        if ($type === MembershipPlace::PROGRAM) {
            $given = array_map('intval', $this->eligibility->getProgramIdsEligibleWithoutDirectBinding($collaboratorId, $placeIds));
        } elseif ($type === MembershipPlace::DISTRIBUTOR) {
            $request = new PlacesStillGivenRequested($collaboratorId, MembershipPlace::DISTRIBUTOR, $placeIds);
            $this->events->broadcast($request);
            $given = $request->getStillGiven();
        } else {
            return [];
        }

        return array_values(array_filter($placeIds, static fn(int $placeId): bool => in_array($placeId, $given, true)));
    }
}
