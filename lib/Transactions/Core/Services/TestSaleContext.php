<?php

namespace Siren\Transactions\Core\Services;

/**
 * Whether the sale being recorded is a test sale an admin sent.
 *
 * A test sale shows a new merchant what Siren does with a sale before a real
 * store is connected. It runs through the same path a store's sale takes: a
 * referral visit for the collaborator's tracking code, then the sale itself.
 * While it runs, this context is set, and the parts of that path that reach
 * money, billing or the outside world read it:
 *
 * - The transaction is stored with `isTest` set, and its rewards are held
 *   with the test sale reason, so they are never approved automatically,
 *   never paid, and left out of balances and earnings.
 * - The visit neither reads nor sets the visitor cookie or header, so each
 *   test sale gets a visit of its own.
 * - Nothing is counted toward the usage meter or the activity reports.
 * - No outgoing webhook or email is queued.
 *
 * A store's own test mode runs the same way. A delivery on Siren Cloud's
 * Stripe test-mode connection is recorded through the live path inside this
 * context, so its sale, conversions and rewards are marked and held exactly
 * like a test sale an admin sent. The store records it writes are kept under
 * the store's test integration ({@see self::testIntegration()}), such as
 * `stripe_test`, so a test order, customer, product or coupon never meets a
 * live one with the same id.
 *
 * The context lives for one request. The container shares one instance, so
 * the service that sends the sale and the listeners it reaches agree.
 *
 * @see \Siren\Obligations\Core\Enums\ObligationHoldReasons::TestSale
 */
class TestSaleContext
{
    /** What marks an integration as a store's test mode, as in `stripe_test`. */
    public const TEST_INTEGRATION_SUFFIX = '_test';

    /** How many run() calls are running. */
    protected int $depth = 0;

    /**
     * The integration a store's test-mode records are kept under: `stripe`
     * becomes `stripe_test`.
     */
    public static function testIntegration(string $integration): string
    {
        return self::isTestIntegration($integration) ? $integration : $integration . self::TEST_INTEGRATION_SUFFIX;
    }

    /**
     * Whether an integration is a store's test mode, such as `stripe_test`.
     */
    public static function isTestIntegration(string $integration): bool
    {
        return $integration !== self::TEST_INTEGRATION_SUFFIX && str_ends_with($integration, self::TEST_INTEGRATION_SUFFIX);
    }

    /**
     * The live integration a test-mode one belongs to: `stripe_test` is `stripe`'s.
     */
    public static function liveIntegration(string $integration): string
    {
        return self::isTestIntegration($integration)
            ? substr($integration, 0, -strlen(self::TEST_INTEGRATION_SUFFIX))
            : $integration;
    }

    /**
     * Runs work as a test sale when it is one, and as it is otherwise.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function runIf(bool $isTest, callable $work): mixed
    {
        return $isTest ? $this->run($work) : $work();
    }

    /**
     * Runs work as a test sale, then puts the previous state back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(callable $work): mixed
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;
        }
    }

    /**
     * Whether a test sale is being recorded.
     */
    public function isActive(): bool
    {
        return $this->depth > 0;
    }
}
