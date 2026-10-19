<?php

namespace Siren\Users\Core\Interfaces;

/**
 * The security-relevant slice of the audit trail that lib-level auth
 * endpoints report into. Implementations decide where entries land;
 * the SaaS logger also records logins, refreshes, and rate-limit hits
 * from its own middleware — this interface only names what lib calls.
 *
 * @see \Siren\SaaS\Services\SecurityAuditLogger
 */
interface SecurityAuditLog
{
    /**
     * A sign-in that was let in.
     *
     * @param int $orgId The org signed into, or 0 when the caller has not
     *        picked one yet (the two-step sign-in).
     */
    public function logLoginSuccess(string $email, int $orgId, string $ip): void;

    /**
     * A sign-in that was refused.
     *
     * @param string $reason A short machine-readable cause, for example
     *        "invalid_credentials", "rate_limited" or an entitlement code.
     * @param int $orgId The org the caller tried to sign into, or 0 when the
     *        request named none.
     */
    public function logLoginFailed(string $email, string $ip, string $reason, int $orgId = 0): void;

    public function logLogout(int $userId, string $ip): void;

    public function logPasswordReset(string $email, string $ip): void;
}
