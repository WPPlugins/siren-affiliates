<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Models\Policies\UserCanDoActionPolicy;
use Siren\Vendor\PHPNomad\Auth\Models\Session;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Notes\Core\Models\AnyHandwrittenNote;
use Siren\Notes\Core\Models\DeletedNoteText;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Who may change a handwritten note.
 *
 * Whoever may write notes writes them. Only a note's author edits it, at any
 * time, so nobody puts words in a colleague's mouth. Every edit keeps the text
 * it replaced, so a note stays a record. The author deletes their own note, and
 * an admin deletes any. A deletion keeps the text too, and only admins and
 * platform managers read it ({@see DeletedNoteText}).
 *
 * An admin here is whoever may delete any member's handwritten note
 * ({@see AnyHandwrittenNote}). Each platform grants that to its admins and
 * refuses it to every other role, so this code names an admin without
 * reading a role that only one platform has.
 */
class HandwrittenNoteAccess
{
    public const REFUSED_NOT_AUTHOR = 'Only the author can edit a note.';

    public const REFUSED_DELETED = 'Only an admin or a manager can read a deleted note.';

    public function __construct(
        protected HandwrittenNoteService $notes,
        protected ActingMember $member,
        protected AuthPolicyEvaluatorService $evaluator,
        protected CurrentUserResolverStrategy $users
    ) {
    }

    public function mayEdit(Note $note): bool
    {
        return $this->editRefusal($note) === null;
    }

    /**
     * Why the signed-in member may not edit a note, or null when they may.
     * The route says it, so the screen and the server never disagree.
     */
    public function editRefusal(Note $note): ?string
    {
        return $this->mayEditWrittenBy($this->notes->authorOf($note)) ? null : self::REFUSED_NOT_AUTHOR;
    }

    /**
     * The id of the member who wrote a note, or null when no member is linked.
     */
    public function authorOf(Note $note): ?int
    {
        return $this->notes->authorOf($note);
    }

    public function mayDelete(Note $note, Request $request): bool
    {
        return $this->mayDeleteWrittenBy($this->notes->authorOf($note), $request->getUser());
    }

    /**
     * Whether the signed-in member wrote a note, given the member it links.
     */
    public function mayEditWrittenBy(?int $authorId): bool
    {
        $member = $this->member->current();

        return $member !== null && $authorId === $member['id'];
    }

    /**
     * Whether the signed-in member may delete a note, given the member it
     * links. Pass the user the request carries, or leave it out to ask the
     * session the member is signed in with.
     */
    public function mayDeleteWrittenBy(?int $authorId, ?User $user = null): bool
    {
        return $this->mayEditWrittenBy($authorId) || $this->isAdmin($user ?? $this->users->getCurrentUser());
    }

    /**
     * Whether a member may read what a deleted note said. Pass the user the
     * request carries, or leave it out to ask the session the member is signed
     * in with.
     */
    public function mayReadDeleted(?User $user = null): bool
    {
        return $this->holds(ActionTypes::Read, DeletedNoteText::class, $user ?? $this->users->getCurrentUser());
    }

    public function isAdmin(?User $user): bool
    {
        return $this->holds(ActionTypes::Delete, AnyHandwrittenNote::class, $user);
    }

    /**
     * @param class-string $target
     */
    private function holds(string $action, string $target, ?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        return $this->evaluator->evaluatePolicies(
            [new UserCanDoActionPolicy()],
            $user,
            new Session(new Action($action, $target), SessionContexts::Rest)
        );
    }
}
