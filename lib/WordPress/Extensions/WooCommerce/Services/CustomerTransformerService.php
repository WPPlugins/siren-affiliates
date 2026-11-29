<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Models\CustomerFact;
use Siren\WordPress\Integration\Customers\WordPressCustomerFacts;
use WC_Order;

/**
 * Names the shopper behind a WooCommerce order.
 *
 * The checkout step runs in the shopper's own checkout request, so their
 * tracking cookie is theirs. The sale names its buyer through
 * {@see factFor()}, in whatever request raises it: the shopper's checkout, a
 * payment gateway's callback, staff confirming the order, or an importer.
 * factFor reads only the order, never the request, so the buyer is always
 * the order's.
 *
 * A shopper with an account is named by it. A guest, whose order has
 * customer id 0, is named by the hash of their billing email, under
 * WooCommerce. The billing email is hashed here and dropped.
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
     * by their billing email. The order names itself as the record, so a
     * warning that the email could not be hashed says which order it was.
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
            $opportunityId,
            'wc_order ' . $order->get_id()
        );
    }
}
