<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Models\CustomerFact;
use Siren\WordPress\Integration\Customers\WordPressCustomerFacts;
use WC_Order;

/**
 * Identifies the shopper behind a WooCommerce checkout.
 *
 * It runs in the shopper's own checkout request, so their tracking cookie is
 * theirs. A shopper with an account is named by it. A guest, whose order has
 * customer id 0, is named by the hash of their billing email, under
 * WooCommerce. The billing email is hashed here and dropped.
 *
 * A checkout that isn't on a tracked visit identifies no one, so Siren never
 * keeps a customer that touched none of its data.
 */
class CustomerTransformerService
{
    /** WooCommerce's integration id. */
    public const INTEGRATION = 'wc';

    public function __construct(protected WordPressCustomerFacts $facts)
    {
    }

    /**
     * @param mixed $order The order or its id, as the checkout hook passes it.
     */
    public function getCustomerIdentifiedEvent($order): ?CustomerIdentified
    {
        if (!$order instanceof WC_Order) {
            $order = is_numeric($order) && (int) $order > 0 ? new WC_Order((int) $order) : null;
        }

        if ($order === null || (int) $order->get_id() <= 0) {
            return null;
        }

        $userId = (int) $order->get_user_id();
        $opportunityId = $this->facts->shopperOpportunity($userId > 0 ? $userId : null);

        if ($opportunityId === null) {
            return null;
        }

        $fact = $this->factFor($order, $opportunityId);

        return $fact->namesSomeone() ? new CustomerIdentified($fact, true) : null;
    }

    /**
     * The customer an order names: the account that placed it, or the guest
     * by their billing email.
     */
    public function factFor(WC_Order $order, ?int $opportunityId): CustomerFact
    {
        $userId = (int) $order->get_user_id();

        return $this->facts->fact(
            self::INTEGRATION,
            $userId > 0 ? $userId : null,
            null,
            (string) $order->get_billing_email(),
            WordPressCustomerFacts::nameOf((string) $order->get_billing_first_name(), (string) $order->get_billing_last_name()),
            $opportunityId
        );
    }
}
