<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\RuleTriggers\MembershipRuleTriggerCause;
use Siren\RuleTriggers\Core\Interfaces\CarriesRuleTriggerCause;
use Siren\RuleTriggers\Core\Models\RuleTriggerCause;

/**
 * A collaborator joined more: programs, distributors, or
 * collaborator groups on plans that have them.
 *
 * It fires once per collaborator per action, listing everything that action
 * gave them, from every path that adds: an edit of the collaborator, a
 * manager creating an active collaborator with places picked, a bulk
 * action, the REST API, a recipe, an edit of a program, distributor or
 * group, a signup through another form, and the approval of their request
 * for more. A collaborator who is not active, or who becomes active in the
 * same action, does not raise it. What an applicant gets when they are
 * approved belongs to {@see CollaboratorAccountReady}.
 *
 * It carries the collaborator as they stand after the change, the ids of
 * what they joined, and what put them there, as {@see CollaboratorLeft}
 * carries what took them out: a person, a form, a recipe, an enroller, a
 * migration, or unknown when the path named no cause.
 *
 * It hands that cause to rule triggers ({@see CarriesRuleTriggerCause}),
 * mapped by {@see MembershipRuleTriggerCause}, so a join an enroller made
 * reaches every consumer as that enroller's rule at its chain depth, and the
 * dispatcher refuses a join past the chain limit.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins Raises it.
 */
final class CollaboratorJoined implements Event, CarriesRuleTriggerCause
{
    public readonly MembershipCause $cause;

    /**
     * What tells this happening apart from a later one of the same kind for
     * the same collaborator, such as a second join into the same programs,
     * since the event carries no time and no record of its own. The raiser
     * may pass one. Otherwise each event object gets a fresh random one,
     * 16 hex characters, kept for the object's life, so a redelivered event
     * keeps its id and two raisings never share one. Rule triggers put it in
     * the subject's `recordIds` under `happening`, so it reaches the key.
     */
    public readonly string $happeningId;

    /**
     * @param list<int> $programIds The programs the action added them to.
     * @param list<int> $distributorIds The distributors the action added them to.
     * @param list<int> $groupIds The collaborator groups the action added them to.
     * @param string|null $happeningId See {@see $happeningId}. Null for a fresh one.
     * @param MembershipCause|null $cause What added them. Null reads as unknown. Never failed.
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
        return 'collaborator_joined';
    }
}
