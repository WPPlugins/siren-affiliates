<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Ends every session an account holds, in every org, without knowing the
 * tokens.
 *
 * Two moments raise it. Confirming an email address ends every session the
 * account held before, so a session opened by someone who only typed the
 * address cannot outlive the owner proving it. A password change ends every
 * session issued before it, so a reset locks out whoever held the account.
 *
 * Unlike {@see OrgSessionFloors}, a token issued in the same second as the
 * floor survives. The request that raises the floor issues the next session
 * itself, often within that second, and that session must keep working. A
 * token issued in that second before the floor was raised survives too,
 * which is one second of a 30-day life.
 */
class AccountSessionFloors extends RevocationFloors
{
    /** The longest a session token lives: the refresh token's 30 days. */
    public const LONGEST_TOKEN_SECONDS = 2592000;

    /**
     * Refuses every token the account holds that was issued before now.
     *
     * @throws DatastoreErrorException
     */
    public function raise(int $userId): void
    {
        $this->raiseForAt((string) $userId, time());
    }

    /**
     * Refuses every token the account holds that was issued before the
     * moment, such as when its password last changed. A floor already above
     * that moment stays.
     *
     * @throws DatastoreErrorException
     */
    public function raiseTo(int $userId, int $moment): void
    {
        // No token issued before a moment this long ago is still alive, so
        // a password changed that long ago needs no floor. Without this, an
        // old change would write a floor the revoked list prunes at once,
        // on every renewal.
        if ($moment + $this->lifetime() <= time()) {
            return;
        }

        $this->raiseForAt((string) $userId, $moment);
    }

    /**
     * Whether a token issued at $issuedAt for the account is refused: issued
     * in an earlier second than the floor.
     */
    public function refuses(int $userId, int $issuedAt): bool
    {
        // The base refuses a token issued at or before the floor. One second
        // later in the comparison keeps a token from the floor's own second.
        return $this->refusesFor((string) $userId, $issuedAt + 1);
    }

    protected function kind(): string
    {
        return 'account-session-floor';
    }

    protected function lifetime(): int
    {
        return self::LONGEST_TOKEN_SECONDS;
    }
}
