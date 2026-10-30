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
}
