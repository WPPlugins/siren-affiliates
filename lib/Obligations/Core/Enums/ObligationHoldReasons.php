<?php

namespace Siren\Obligations\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Why the engine held a reward for an admin's review.
 *
 * A held reward is a `draft` obligation that carries one of these reasons.
 * It waits like any draft for its conversion to be approved, except that a
 * program's auto-approve setting does not approve it. An admin approves or
 * rejects its conversion, or the reward itself, and that is the review. The
 * reason stays on the obligation afterwards as the record of why it waited.
 *
 * @see \Siren\Obligations\Core\Models\Obligation::isHeldForReview()
 * @see \Siren\Conversions\Engine\Core\Services\TransactionConversionAutoApprover
 */
class ObligationHoldReasons
{
    use Enum;

    /**
     * The reward was paid on lines in a currency the program does not pay
     * in. Siren does not convert currencies, so the reward is the lines'
     * value read at face value in the program's currency, and an admin
     * decides whether that is what the collaborator is owed.
     */
    public const ForeignCurrency = 'foreign_currency';

    /**
     * The reward came from a test sale an admin sent. It shows what a real
     * sale would earn, and it is never paid: payouts leave it out, and so do
     * balances and earnings. Deleting the test data removes it.
     *
     * @see \Siren\Transactions\Core\Services\TestSaleContext
     */
    public const TestSale = 'test_sale';

    /**
     * The program's sale rules could not tell who placed the sale, so the
     * engine could not know whether the collaborator bought it themself.
     * Nobody was left out, and an admin decides whether the reward stands.
     *
     * @see \Siren\Incentives\Core\Services\SaleRuleCheck
     */
    public const OwnPurchaseUnchecked = 'own_purchase_unchecked';

    /**
     * The reason a reward shows when both apply: the one that matters more,
     * or the first when they rank the same. Null when neither applies.
     *
     * A reward holds one reason, so it shows the one that matters most. A
     * test sale is never paid. An unchecked buyer may be someone a rule
     * leaves out, so the reward may not be owed at all. A foreign currency
     * only questions the amount. (The ranks live in a method, since every
     * constant here is read as one of the reasons.)
     */
    public static function stronger(?string $first, ?string $second): ?string
    {
        if ($first === null || $second === null) {
            return $first ?? $second;
        }

        return self::rank($second) > self::rank($first) ? $second : $first;
    }

    protected static function rank(string $reason): int
    {
        return match ($reason) {
            self::TestSale => 3,
            self::OwnPurchaseUnchecked => 2,
            self::ForeignCurrency => 1,
            default => 0,
        };
    }

    /**
     * The hold a reward's replacement keeps from the reward it replaces,
     * when a refund works the reward out again. A test sale's reward stays
     * a test reward, and a reward held because nobody could tell who bought
     * the sale stays held, since working out the amount again does not
     * answer that. A foreign currency hold is not kept: working the reward
     * out again asks for it again when the lines still call for it.
     */
    public static function keptOnReplacement(?string $reason): ?string
    {
        return in_array($reason, [self::TestSale, self::OwnPurchaseUnchecked], true) ? $reason : null;
    }
}
