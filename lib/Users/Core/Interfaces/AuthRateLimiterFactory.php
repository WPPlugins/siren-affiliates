<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Builds per-endpoint rate-limit middleware for credential-adjacent
 * surfaces (login, register, password reset) — the endpoints where
 * unthrottled retries are an attack, not a nuisance.
 *
 * Implementations own the counting backend and the fail-open/closed
 * policy; callers only name the scope and budget.
 *
 * @see \Siren\SaaS\Auth\RateLimitMiddlewareFactory
 */
interface AuthRateLimiterFactory
{
    /**
     * @param string $key Scope prefix (e.g. 'login') — one budget per scope.
     * @param int $limit Attempts allowed within the window.
     * @param int $windowSec Window length in seconds.
     */
    public function forEndpoint(string $key, int $limit, int $windowSec): Middleware;

    /**
     * Counts every request against two budgets: one for the pair of client
     * address and account, and a higher one for the address alone. People who
     * share an address then spend separate budgets, and one address working
     * through many accounts still hits the ceiling.
     *
     * @param string $key Scope prefix (e.g. 'forgot_password').
     * @param string $accountParam Request parameter that names the account or
     *                             token the request is aimed at (e.g. 'email').
     * @param int $accountLimit Requests allowed per address and account.
     * @param int $addressLimit Requests allowed per address across all accounts.
     * @param int $windowSec Window length in seconds.
     */
    public function forAccountEndpoint(
        string $key,
        string $accountParam,
        int $accountLimit,
        int $addressLimit,
        int $windowSec
    ): Middleware;

    /**
     * A limiter that counts failures only, for sign-in. Same two budgets as
     * {@see forAccountEndpoint()}, and an optional third for one account
     * across every address.
     *
     * @param string $key Scope prefix (e.g. 'login').
     * @param int $accountLimit Failures allowed per address and account.
     * @param int $addressLimit Failures allowed per address across all accounts.
     * @param int $windowSec Window length in seconds.
     * @param int $accountWideLimit Failures allowed per account across all
     *                              addresses. Zero means no such ceiling.
     */
    public function forFailures(
        string $key,
        int $accountLimit,
        int $addressLimit,
        int $windowSec,
        int $accountWideLimit = 0
    ): AuthFailureLimiter;
}
