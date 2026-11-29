<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\CollaboratorLeft;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromDistributor;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService;

/**
 * Announces that collaborators left places, once per action per person, the
 * mirror of {@see CollaboratorJoins}, on a site that keeps its own records
 * and on Siren Cloud.
 *
 * A path that removes people through the {@see MembershipLedger} hands the
 * changes it got back to announceChanges() in the same request. A site that
 * reads its records from Siren Cloud binds
 * {@see \Siren\Collaborators\Remote\Service\Services\CloudAnnouncedLeaves}
 * in its place.
 */
class CollaboratorLeaves implements \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer
{
    /** The kinds of place a leave lists. */
    private const PLACE_TYPES = [MembershipPlace::PROGRAM, MembershipPlace::DISTRIBUTOR, MembershipPlace::COLLABORATOR_GROUP];

    /** The one reading of what a group still gives them, shared with the enroller engine. */
    protected PlacesGivenOtherwise $givenOtherwise;

    public function __construct(
        protected ProgramEligibilityResolverProviderService $eligibility,
        protected EventStrategy $events
    ) {
        $this->givenOtherwise = new PlacesGivenOtherwise($eligibility, $events);
    }

    /**
     * Announces the removals the changes report, collaborator by
     * collaborator, in the order a change first reports each one removed:
     * the changes in the order given, and within a change the collaborators
     * in the order its outcomes list them. An outcome other than removed,
     * such as not there, gives a collaborator no place in that order. Each
     * collaborator's events all go out before the next collaborator's.
     *
     * For each collaborator it first raises the per-place removal events for
     * every place a change removed them from: one
     * {@see \Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram}
     * per program and one
     * {@see \Siren\Collaborators\Core\Events\CollaboratorRemovedFromDistributor}
     * per distributor, naming the member who acted
     * ({@see MembershipCause::actingMember()}): the person a person cause
     * names, or the member who deleted an enroller and chose to take its
     * people out, and null otherwise. Groups raise their own removed event from
     * their kind. The order of those events among one collaborator's places
     * is free, as it is in `CloudAnnouncedLeaves`, which raises the programs
     * before the distributors. No listener depends on it.
     *
     * Then it raises one {@see CollaboratorLeft} listing the places the
     * person is really out of. A program a collaborator group still enrolls
     * them in, as
     * {@see ProgramEligibilityResolverProviderService::getProgramIdsEligibleWithoutDirectBinding()}
     * answers, keeps its removal event and is left off the leave. So does a
     * distributor they are still in, which it asks with one
     * {@see \Siren\Collaborators\Core\Events\PlacesStillGivenRequested} of
     * type MembershipPlace::DISTRIBUTOR listing the distributors removed,
     * and the Distributions domain answers. When no place is left, no leave
     * is raised. It reads programs only for a collaborator who left a
     * program, and asks about distributors only for one who left a
     * distributor.
     *
     * The leave's identity is "collaborator_left:{collaboratorId}:" followed
     * by the tokens of the changes that removed them, sorted and joined with
     * commas.
     *
     * @param list<MembershipChange> $changes
     * @return list<CollaboratorLeft> In the order a change first reports each collaborator removed.
     * @throws DatastoreErrorException When the read of what a group still gives them, or an answer to the distributor request, fails. The removal events raised before it stand.
     */
    public function announceChanges(array $changes, MembershipCause $cause): array
    {
        $actorId = $cause->actingMember();
        $leaves = [];

        foreach ($this->removalsByCollaborator($changes) as $collaboratorId => $removal) {
            foreach ($removal[MembershipPlace::PROGRAM] as $programId) {
                $this->events->broadcast(new CollaboratorRemovedFromProgram($collaboratorId, $programId, $actorId));
            }

            foreach ($removal[MembershipPlace::DISTRIBUTOR] as $distributorId) {
                $this->events->broadcast(new CollaboratorRemovedFromDistributor($collaboratorId, $distributorId, $actorId));
            }

            $programIds = $this->programsLeft($collaboratorId, $removal[MembershipPlace::PROGRAM]);
            $distributorIds = $this->distributorsLeft($collaboratorId, $removal[MembershipPlace::DISTRIBUTOR]);
            $groupIds = $removal[MembershipPlace::COLLABORATOR_GROUP];

            if ($programIds === [] && $distributorIds === [] && $groupIds === []) {
                continue;
            }

            $tokens = $removal['tokens'];
            sort($tokens, SORT_STRING);

            $left = new CollaboratorLeft(
                $collaboratorId,
                $cause,
                'collaborator_left:' . $collaboratorId . ':' . implode(',', $tokens),
                $programIds,
                $distributorIds,
                $groupIds
            );
            $this->events->broadcast($left);
            $leaves[] = $left;
        }

        return $leaves;
    }

    /**
     * What the changes removed each collaborator from, and the tokens of the
     * changes that removed them, keyed by collaborator in the order a change
     * first reports each one removed. Each list holds a place once, in the
     * order the changes report it.
     *
     * @param list<MembershipChange> $changes
     * @return array<int, array{program: list<int>, distributor: list<int>, collaborator_group: list<int>, tokens: list<string>}>
     */
    protected function removalsByCollaborator(array $changes): array
    {
        $removals = [];

        foreach ($changes as $change) {
            $type = $change->place->type;

            foreach ($change->removed() as $collaboratorId) {
                $removals[$collaboratorId] ??= [
                    MembershipPlace::PROGRAM => [],
                    MembershipPlace::DISTRIBUTOR => [],
                    MembershipPlace::COLLABORATOR_GROUP => [],
                    'tokens' => [],
                ];

                if (in_array($type, self::PLACE_TYPES, true) && !in_array($change->place->id, $removals[$collaboratorId][$type], true)) {
                    $removals[$collaboratorId][$type][] = $change->place->id;
                }

                if (!in_array($change->token, $removals[$collaboratorId]['tokens'], true)) {
                    $removals[$collaboratorId]['tokens'][] = $change->token;
                }
            }
        }

        return $removals;
    }

    /**
     * The programs removed that no collaborator group still enrolls the
     * collaborator in, in the order given, as {@see PlacesGivenOtherwise}
     * reads it. Reads nothing when no program was removed.
     *
     * @param list<int> $programIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function programsLeft(int $collaboratorId, array $programIds): array
    {
        return $this->givenOtherwise->notGivenOtherwise($collaboratorId, MembershipPlace::PROGRAM, $programIds);
    }

    /**
     * The distributors removed that the collaborator is not still in by
     * another path, as the Distributions domain answers
     * {@see \Siren\Collaborators\Core\Events\PlacesStillGivenRequested} through {@see PlacesGivenOtherwise},
     * in the order given. Asks nothing when no distributor was removed.
     *
     * @param list<int> $distributorIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function distributorsLeft(int $collaboratorId, array $distributorIds): array
    {
        return $this->givenOtherwise->notGivenOtherwise($collaboratorId, MembershipPlace::DISTRIBUTOR, $distributorIds);
    }
}
