<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Ends every session an account holds in one org, past and present, without
 * knowing the tokens.
 *
 * Unlinking a collaborator removes the account's collaborator membership in
 * that org, so its tokens stop working at once. Linking the collaborator again
 * would bring a membership back, and with it every access and refresh token
 * issued before the unlink. A floor stops that: tokens for the account and org
 * issued at or before it are refused for good.
 */
class OrgSessionFloors extends RevocationFloors
{
    /** The longest a session token lives: the refresh token's 30 days. */
    public const LONGEST_TOKEN_SECONDS = 2592000;

    /**
     * Refuses every token the account holds in the org from now back.
     *
     * @throws DatastoreErrorException
     */
    public function raise(int $userId, int $orgId): void
    {
        $this->raiseFor($userId . ':' . $orgId);
    }

    /**
     * Whether a token issued at $issuedAt for the account and org is refused.
     */
    public function refuses(int $userId, int $orgId, int $issuedAt): bool
    {
        return $this->refusesFor($userId . ':' . $orgId, $issuedAt);
    }

    protected function kind(): string
    {
        return 'org-session-floor';
    }

    protected function lifetime(): int
    {
        return self::LONGEST_TOKEN_SECONDS;
    }
}
