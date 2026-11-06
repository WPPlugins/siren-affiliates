<?php

namespace Siren\Collaborators\Core\Models;

/**
 * What happened when Siren tried to link one collaborator to an account.
 *
 * A link is the user-to-collaborator mapping in the collaborator's org. An
 * account holds at most one collaborator per org, and a collaborator belongs
 * to at most one account, so a link can be refused for either reason. The
 * refusal names the collaborator, so the caller can tell the person which
 * org and which record it was.
 *
 * @see \Siren\Collaborators\Service\Services\CollaboratorAccountService
 */
final class CollaboratorLinkOutcome
{
    /** The link is new. */
    public const LINKED = 'linked';

    /** The collaborator was already linked to this account. Nothing changed. */
    public const ALREADY_LINKED = 'already-linked';

    /** The account already holds a different collaborator in this org. */
    public const HAS_OTHER_COLLABORATOR = 'has-other-collaborator';

    /** Another account already holds this collaborator. */
    public const LINKED_TO_ANOTHER_ACCOUNT = 'linked-to-another-account';

    /** The collaborator is in the trash, so no account is attached to it. */
    public const TRASHED = 'trashed';

    /** The person was invited and has not accepted, so they are not a collaborator yet. */
    public const INVITED = 'invited';

    /** A datastore error stopped the link. It is logged. */
    public const FAILED = 'failed';

    public function __construct(
        public readonly int $orgId,
        public readonly int $collaboratorId,
        public readonly string $status,
    ) {
    }

    /**
     * Whether the account holds the collaborator now, new or not.
     */
    public function isLinked(): bool
    {
        return $this->status === self::LINKED || $this->status === self::ALREADY_LINKED;
    }
}
