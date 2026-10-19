<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Retires every copy of a collaborator's invite once one copy is used.
 *
 * "Send Signup Email" can send a collaborator several invites, each its own
 * token. Spending one leaves the others good. So every time the collaborator
 * is linked to an account or unlinked from one, a floor is raised: an invite
 * signed at or before it is refused, whichever copy it is. Only an invite sent
 * after the change works.
 */
class InviteFloors extends RevocationFloors
{
    /** The longest an invite lives: a week. */
    public const INVITE_SECONDS = 604800;

    /**
     * @throws DatastoreErrorException
     */
    public function raise(int $orgId, int $collaboratorId): void
    {
        $this->raiseFor($orgId . ':' . $collaboratorId);
    }

    public function refuses(int $orgId, int $collaboratorId, int $issuedAt): bool
    {
        return $this->refusesFor($orgId . ':' . $collaboratorId, $issuedAt);
    }

    protected function kind(): string
    {
        return 'collaborator-invite-floor';
    }

    protected function lifetime(): int
    {
        return self::INVITE_SECONDS;
    }
}
