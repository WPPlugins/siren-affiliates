<?php

namespace Siren\Fulfillments\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Why an automatic payout is waiting on its collaborator.
 *
 * A waiting payout is an `unpaid` payout that carries one of these reasons.
 * Nothing went wrong on the merchant's side: the payout provider is set up,
 * but the collaborator has not given it somewhere to send the money. The
 * payout stays owed like any unpaid payout, and Siren sends it on its own
 * once the collaborator finishes their payout setup. A failed payout is a
 * different case, where the provider refused a send it could have made.
 *
 * Each reason names the payout method the collaborator has to set up, so the
 * merchant's screens can say which one, and the send that follows setup only
 * picks up the payouts that setup unblocked.
 *
 * @see \Siren\Fulfillments\Core\Models\Payout::isWaitingOnCollaborator()
 * @see \Siren\Fulfillments\Core\Exceptions\PayoutRecipientNotReadyException
 */
class PayoutWaitingReasons
{
    use Enum;

    /** The collaborator has not connected a Stripe account. */
    public const StripeAccountMissing = 'stripe_account_missing';

    /** The collaborator has not given a PayPal email address. */
    public const PayPalEmailMissing = 'paypal_email_missing';

    /**
     * The collaborator connected a Stripe account, but Stripe cannot send it
     * transfers yet because its onboarding is unfinished.
     */
    public const StripeAccountIncomplete = 'stripe_account_incomplete';

    /**
     * The id of the payout method the reason waits on, or null for a reason
     * this version does not know.
     */
    public static function methodOf(?string $reason): ?string
    {
        // A match, not a constant: the enum reads every constant it declares
        // as one of its values.
        return match ($reason) {
            self::StripeAccountMissing, self::StripeAccountIncomplete => 'stripe',
            self::PayPalEmailMissing => 'paypal',
            default => null,
        };
    }

    /**
     * The reasons that wait on the given payout method.
     *
     * @return list<string>
     */
    public static function forMethod(string $methodId): array
    {
        return array_values(array_filter(self::getValues(), static fn(string $reason): bool => self::methodOf($reason) === $methodId));
    }
}
