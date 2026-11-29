<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\MembershipCause;

/**
 * A collaborator left programs, distributors or collaborator groups.
 *
 * It fires once per collaborator per action, after that action's per-place
 * removal events, whatever the collaborator's status. It lists the places
 * the action took them out of that they are really out of: a program a
 * collaborator group still enrolls them in, or a distributor they are still
 * in through a group, keeps its removal event and is left off this list.
 * When that leaves no place, it does not fire. An
 * action that removes nothing raises nothing.
 *
 * It fires on Siren Cloud and on a site that keeps its own records. A site
 * that reads its records from Siren Cloud raises only the per-place removal
 * events, and Cloud's own route, which the site's removal reaches, raises
 * this in the site's organization.
 *
 * Deleting the collaborator, or the program, distributor or group itself,
 * is not a leave and does not raise it.
 *
 * It is raised in the request that made the removal. A crash between the
 * removal and the announcement loses it, and nothing raises it later. Each
 * action raises it under a key no other action shares, so a listener can
 * tell a repeat delivery of one leave from a second leave.
 *
 * It carries the collaborator's id, so nothing has to be read to raise it.
 * A listener that needs the record reads it.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorLeaves Raises it.
 */
final class CollaboratorLeft implements Event
{
    /**
     * @param MembershipCause $cause What took them out: its source is person, form, recipe, enroller, migration or unknown, never failed.
     * @param list<int> $programIds The programs the action took them out of, less those a collaborator group still enrolls them in.
     * @param list<int> $distributorIds The distributors the action took them out of, less those they are still in through a group.
     * @param list<int> $groupIds The collaborator groups the action took them out of.
     * @param string $dedupeKey "collaborator_left:" then the collaborator id and the tokens of the
     *                          ledger calls that removed them. Every ledger call has its own token,
     *                          so two leaves never share a key.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly MembershipCause $cause,
        public readonly string $dedupeKey,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = []
    ) {
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public static function getId(): string
    {
        return 'collaborator_left';
    }
}
