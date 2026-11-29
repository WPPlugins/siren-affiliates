<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Someone applied: a new applicant confirmed their email address.
 *
 * It fires once, when the confirmation link moves them out of
 * `unvalidated`, not when the form is first submitted, because until then
 * the address may not be theirs. It covers new applicants only. An existing
 * collaborator who applies for more is announced by
 * {@see CollaboratorJoined} once the request is approved. A second press of
 * the confirmation link raises nothing.
 *
 * It carries the collaborator as they stand after confirming, `pending`
 * while they wait for approval, and what they applied for, by id. A form
 * that approves on signup approves them right after this, and says so
 * ({@see $awaitsApproval}), since the approved email that follows is the one
 * that tells them what comes next.
 *
 * @see \Siren\Collaborators\Service\Listeners\ValidateNewCollaborator Raises it.
 */
final class CollaboratorApplied implements Event
{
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
     * @param list<int> $programIds The programs they applied to.
     * @param list<int> $distributorIds The distributors they applied to, which only a Siren Cloud application form names.
     * @param list<int> $groupIds The collaborator groups they applied to, which only a Siren Cloud application form names.
     * @param bool $awaitsApproval Whether they wait for a manager's decision. False when the form approves on signup.
     * @param string|null $happeningId See {@see $happeningId}. Null for a fresh one.
     */
    public function __construct(
        public readonly Collaborator $collaborator,
        public readonly array $programIds = [],
        public readonly array $distributorIds = [],
        public readonly array $groupIds = [],
        public readonly bool $awaitsApproval = true,
        ?string $happeningId = null
    ) {
        $this->happeningId = $happeningId ?? bin2hex(random_bytes(8));
    }

    public static function getId(): string
    {
        return 'collaborator_applied';
    }
}
