<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Users\Core\Models\EntitlementCheck;

/**
 * Checks whether an account holds an active Siren subscription.
 *
 * Implementations consult an entitlement authority (the Siren auth service
 * on the SaaS). The auth flow gates dashboard logins on the result: only an
 * Active check proceeds. Access is license-gated, so an Unavailable outcome
 * fails CLOSED — an authority outage must never grant access.
 *
 * The null default (environments without an entitlement authority — dev,
 * tests, WordPress builds) reports Active so those environments are
 * unaffected by the gate.
 *
 * Implementations must never throw — connectivity or configuration problems
 * are reported as an Unavailable status.
 *
 * @see \Siren\Users\Service\Services\AuthService
 * @see \Siren\Users\Core\Models\EntitlementCheck
 */
interface EntitlementProvider
{
    /**
     * Checks the entitlements held by the account with the given email.
     *
     * Email is the login-gate key: the person has authenticated but not yet
     * selected an org, so the check spans any org they belong to. This is a
     * legitimate one-time lookup, not a durable key — anything that already
     * knows which org it means should prefer {@see checkByOrgRef()}.
     *
     * @param string $email The account email to check.
     * @return EntitlementCheck
     */
    public function check(string $email): EntitlementCheck;

    /**
     * Checks the entitlements held by an org, keyed by its stable reference.
     *
     * The opaque-key path: a caller that already knows its org (e.g. an
     * in-request or per-org background check) resolves the org's subscription
     * directly, instead of routing through a member's mutable email. The
     * subscription lives on the org, so this is also the more direct answer.
     *
     * Whether an Unavailable result fails open or closed is the caller's
     * policy, not part of this contract — the two paths choose oppositely (see
     * {@see check()}).
     *
     * @param string $orgRef The org's stable reference (e.g. "siren-org:19").
     * @return EntitlementCheck
     */
    public function checkByOrgRef(string $orgRef): EntitlementCheck;

    /**
     * Whether this provider is an authoritative source of granular capabilities.
     *
     * An authoritative provider's reported `entitlements` list is the truth
     * about what the account may use, so downstream code enforces it: a
     * capability absent from the list is denied. A non-authoritative provider
     * (the null default in environments without an entitlement authority)
     * carries no capability truth — downstream code treats such a session as
     * unrestricted, exactly as it behaved before the capability layer existed.
     *
     * This mirrors {@see \Siren\Users\Core\Interfaces\IdentityProvider::isAuthoritative()}:
     * the authority owns the decision outright, and its absence means "defer to
     * the pre-existing permissive behaviour", never "deny everything".
     *
     * @return bool
     */
    public function isAuthoritative(): bool;
}
