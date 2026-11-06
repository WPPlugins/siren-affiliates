<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Models\CustomerFact;
use Siren\WordPress\Integration\Customers\WordPressCustomerFacts;

/**
 * Identifies the shopper behind an Easy Digital Downloads purchase.
 *
 * It runs when EDD records the payment in the shopper's checkout. A shopper
 * with an account is named by it. EDD gives guests a customer record of its
 * own, so a guest is named by that id under EDD, with the hash of their
 * email. The email is hashed here and dropped.
 *
 * A purchase that isn't on a tracked visit identifies no one.
 */
class CustomerIdentifiedTransformer
{
    /** Easy Digital Downloads' integration id. */
    public const INTEGRATION = 'edd';

    public function __construct(protected WordPressCustomerFacts $facts)
    {
    }

    /**
     * @param mixed $paymentId
     */
    public function getCustomerIdentifiedEvent($paymentId): ?CustomerIdentified
    {
        $payment = is_numeric($paymentId) && function_exists('edd_get_payment') ? edd_get_payment((int) $paymentId) : null;

        if (!is_object($payment)) {
            return null;
        }

        $userId = (int) ($payment->user_id ?? 0);
        $opportunityId = $this->facts->shopperOpportunity($userId > 0 ? $userId : null);

        if ($opportunityId === null) {
            return null;
        }

        $fact = $this->factFor($payment, $opportunityId);

        return $fact->namesSomeone() ? new CustomerIdentified($fact, true) : null;
    }

    /**
     * The customer a payment names: the account that made it, or the store's
     * customer and their email.
     */
    public function factFor(object $payment, ?int $opportunityId): CustomerFact
    {
        $userId = (int) ($payment->user_id ?? 0);
        $customerId = (int) ($payment->customer_id ?? 0);

        return $this->facts->fact(
            self::INTEGRATION,
            $userId > 0 ? $userId : null,
            $customerId > 0 ? (string) $customerId : null,
            is_string($payment->email ?? null) ? $payment->email : null,
            WordPressCustomerFacts::nameOf(
                is_string($payment->first_name ?? null) ? $payment->first_name : null,
                is_string($payment->last_name ?? null) ? $payment->last_name : null
            ),
            $opportunityId
        );
    }
}
