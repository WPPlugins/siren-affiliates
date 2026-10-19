<?php

namespace Siren\Users\Core\Interfaces;

/**
 * Revocation for otherwise-stateless session tokens: logout records the
 * token's jti here, and session verification refuses anything listed
 * until the token would have expired anyway.
 *
 * @see \Siren\SaaS\Services\TokenBlacklistService
 */
interface SessionRevocationList
{
    /**
     * @param string $jti The token's unique id.
     * @param int $expiresAt Unix time the token expires on its own — the
     *                       entry only needs to outlive the token.
     */
    public function blacklist(string $jti, int $expiresAt): void;

    public function isBlacklisted(string $jti): bool;
}
