<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\RuleTriggers\MembershipRuleTriggerCause;
use Siren\RuleTriggers\Core\Interfaces\CarriesRuleTriggerCause;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;

/**
 * A collaborator who isn't active, and isn't in the Trash, joined more:
 * programs, distributors, or collaborator groups on plans that have them.
 * A pending, invited, inactive or rejected person, or one whose email is
 * not confirmed.
 *
 * It is {@see CollaboratorJoined} for everyone else, raised from the same
 * paths with the same shape, so an enroller on "Joined" acts on a person of
 * any status but the Trash (the founder's ruling of 2026-11-27, AE93). It
 * reaches enrollers alone, through
 * {@see \Siren\Plus\Service\Enrollers\Listeners\EnrollOnJoinWhileNotActive}.
 * The "Joined" email and notice, the `collaborator.joined` webhook and the
 * payout set-up email stay for active collaborators, so no rule trigger
 * lists it and nothing else listens to it. A person who becomes active in
 * the same action raises neither event. What they get when they are
 * approved belongs to {@see CollaboratorAccountReady}.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins Raises it.
 */
final class CollaboratorJoinedWhileNotActive implements Event, CarriesRuleTriggerCause
{
    public readonly MembershipCause $cause;

    /** As {@see CollaboratorJoined::$happeningId}. */
    public readonly string $happeningId;

    /**
     * @param list<int> $programIds The programs the action added them to.
     * @param list<int> $distributorIds The distributors the action added them to.
     * @param list<int> $groupIds The collaborator groups the action added them to.
     * @param string|null $happeningId As {@see CollaboratorJoined}. Null for a fresh one.
     * @param MembershipCause|null $cause What added them. Null reads as unknown.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        ?string $happeningId = null,
        ?MembershipCause $cause = null
    ) {
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
        $this->cause = $cause ?? MembershipCause::unknown();
    }

    public function getCollaboratorId(): int
    {
        return $this->collaborator->getId();
    }

    public function getRuleTriggerCause(): RuleTriggerCause
    {
        return MembershipRuleTriggerCause::of($this->cause);
    }

    public static function getId(): string
    {
        return 'collaborator_joined_while_not_active';
    }
}
