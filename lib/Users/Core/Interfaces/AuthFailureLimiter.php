<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;

/**
 * Limits failed attempts against one account, without punishing success.
 *
 * Two budgets are kept. One is for the pair of client address and account, so
 * one person mistyping a password locks only themselves out and not everyone
 * who shares their office address. The other is a higher ceiling for the
 * address alone, so one address that fails against many different accounts is
 * still stopped and shows up in the security log.
 *
 * A third budget, where the caller asks for one, is for the account across
 * every address. The pair budget alone lets a guesser with many addresses try
 * five passwords from each. The account-wide ceiling caps the total. A hard
 * ceiling would also let that guesser keep the real owner out for as long as
 * the guessing went on, so an address the account has signed in from before
 * is not held to it. The owner at their usual address still gets in, and the
 * guesser cannot earn that standing without the password. The ceiling clears
 * itself when its window ends. No admin has to lift it.
 *
 * Only failures are counted. A correct sign-in costs nothing and clears the
 * pair's count.
 *
 * @see AuthRateLimiterFactory::forFailures()
 */
interface AuthFailureLimiter
{
    /**
     * Refuses the attempt when either budget is already spent. Counts nothing.
     *
     * @param string $account What the attempt is aimed at, usually an email.
     * @throws RestException With status 429 and a `retryAfter` context value.
     */
    public function guard(string $account): void;

    /** Counts one failed attempt against every budget. */
    public function recordFailure(string $account): void;

    /**
     * Counts one request against every budget, then refuses it when any is
     * now over. For requests that cost something whether or not they
     * succeed, such as sending an email. Counting first means requests that
     * arrive together can't all pass before any is counted.
     *
     * @param string $account What the request is aimed at.
     * @throws RestException With status 429 and a `retryAfter` context value.
     */
    public function countAndGuard(string $account): void;

    /**
     * Clears the pair's count after a success, and remembers the address as
     * one this account signs in from. The address ceiling and the
     * account-wide count stay.
     */
    public function recordSuccess(string $account): void;
}
