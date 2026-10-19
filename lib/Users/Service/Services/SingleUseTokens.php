<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastore;

/**
 * Spends signed tokens that must work once: a "Link another email" link and
 * a collaborator invite used to link an account.
 *
 * A spent token's key goes into the revoked-token list the sign-out flow
 * already keeps, under a prefix naming its kind. That list's unique index
 * makes a spend atomic, so two requests racing with one token can't both
 * succeed. The entry lasts as long as the token would have, and the list
 * prunes it after.
 */
class SingleUseTokens
{
    public function __construct(protected RevokedSessionDatastore $spent)
    {
    }

    /**
     * Spends a token.
     *
     * @param string $kind A short prefix naming the kind of token.
     * @param string $key What identifies this token within its kind.
     * @param int $expiresAt When the token stops working on its own.
     * @return bool False when it was already spent.
     * @throws DatastoreErrorException When the spend can't be recorded.
     */
    public function spend(string $kind, string $key, int $expiresAt): bool
    {
        try {
            $this->spent->create(['jti' => $this->entry($kind, $key), 'expiresAt' => max($expiresAt, time() + 1)]);
        } catch (DuplicateEntryException $e) {
            return false;
        }

        return true;
    }

    /**
     * Whether a token was spent, without spending it.
     *
     * @throws DatastoreErrorException
     */
    public function isSpent(string $kind, string $key): bool
    {
        return $this->spent->countAndWhere([
            ['column' => 'jti', 'operator' => '=', 'value' => $this->entry($kind, $key)],
        ]) > 0;
    }

    /**
     * A raw token's key: its hash, so the list holds no usable token.
     */
    public static function keyFor(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    protected function entry(string $kind, string $key): string
    {
        return $kind . ':' . $key;
    }
}
