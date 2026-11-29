<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Enums\PayoutWaitingReasons;
use Siren\Notes\Core\Support\PersonalData;

/**
 * The plain words a payout outcome note uses for its reasons.
 *
 * Each phrase finishes a sentence in a blueprint, so it carries no
 * placeholder and never a secret. A reason this version does not know reads
 * as a general phrase, so an older note never shows a raw code.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterPayoutOutcomeNoteBlueprints
 */
final class PayoutNoteWords
{
    /** The most obligations one note names by number. */
    private const NAMED_LIMIT = 3;

    /**
     * What a payout waits for, to follow "is waiting for".
     */
    public static function waitingFor(?string $reason): string
    {
        return match ($reason) {
            PayoutWaitingReasons::StripeAccountMissing => 'them to connect a Stripe account',
            PayoutWaitingReasons::PayPalEmailMissing => 'them to give a PayPal email address',
            PayoutWaitingReasons::StripeAccountIncomplete => 'their Stripe account setup to finish',
            default => 'them to finish setting up their payout method',
        };
    }

    /**
     * Why a payout was not sent, to follow "because".
     */
    public static function skipped(string $reason, string $currency): string
    {
        $currency = strtoupper(trim($currency));
        $for = $currency === '' ? 'this currency' : $currency;

        return match ($reason) {
            PayoutSkipReasons::OwnerEmailUnconfirmed => "the organization's owner has not confirmed their email address",
            PayoutSkipReasons::CollaboratorGone => 'the collaborator is in the trash or deleted',
            PayoutSkipReasons::CollaboratorNotYetActive => "the collaborator isn't active yet. Siren sends it once they're active",
            PayoutSkipReasons::CollaboratorNeverActive => 'the collaborator was turned away before they were ever active',
            PayoutSkipReasons::NoAutofulfiller => "no automatic payout method is set for {$for}",
            PayoutSkipReasons::MethodUnavailable => "the payout method set for {$for} is not available here",
            PayoutSkipReasons::PlanLacksCapability => "the current plan does not include the payout method set for {$for}",
            default => 'Siren could not send it automatically',
        };
    }

    /**
     * The failure reason as a note may show it.
     *
     * The payout holds the reason with credentials masked, behind the
     * wrapper text each payout method puts on its provider's message. The
     * note already says the payout failed, and a detail is cut at 80
     * characters, so the wrapper is dropped to leave the provider's own error
     * name and message first. This also hides email addresses, IP addresses, long digit
     * runs such as account and card numbers (never a date), and provider
     * account ids, which belong in no activity feed.
     */
    public static function failure(?string $reason): string
    {
        $reason = trim((string) $reason);

        // "Stripe transfer failed for payout 12: " and "PayPal payout failed for payout 12: ".
        $reason = (string) preg_replace('/^(?:Stripe transfer|PayPal payout) failed for payout \d+:\s*/i', '', $reason);
        // PayPal's inner text: keep the HTTP status, drop the words around it.
        $reason = (string) preg_replace('/^PayPal payout request returned (HTTP \d{3}):\s*/i', '$1 ', $reason);
        $reason = (string) preg_replace('/^PayPal payout request failed:\s*/i', '', $reason);
        $reason = trim($reason);

        if ($reason === '') {
            return 'The payout method failed and gave no reason.';
        }

        $reason = PersonalData::scrub($reason);
        $reason = (string) preg_replace('/\b((?:acct|ba|card|pm|src|tok|cus)_)[A-Za-z0-9]+/', '$1[hidden]', $reason);
        $reason = (string) preg_replace('/\b[A-Z]{2}\d{2}(?:\s?[A-Z0-9]{4}){2,7}(?:\s?[A-Z0-9]{1,4})?\b/', '[hidden]', $reason);
        // Card and bank account numbers run 12 to 19 digits. A date is shorter and never matches.
        $reason = (string) preg_replace('/(?<![\d-])\d(?:[\s-]?\d){11,18}(?![\d-])/', '[hidden]', $reason);

        return $reason;
    }

    /**
     * The obligations a note names, to follow "a payout for".
     *
     * @param list<int> $ids
     */
    public static function obligations(array $ids): string
    {
        $count = count($ids);

        if ($count === 1) {
            return 'obligation #' . $ids[0];
        }

        if ($count <= self::NAMED_LIMIT) {
            $last = array_pop($ids);

            return 'obligations ' . implode(', ', array_map(static fn(int $id): string => "#{$id}", $ids)) . ' and #' . $last;
        }

        return "{$count} obligations";
    }
}
