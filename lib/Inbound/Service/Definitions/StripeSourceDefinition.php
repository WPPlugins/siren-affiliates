<?php

namespace Siren\Inbound\Service\Definitions;

use Siren\Inbound\Core\Models\OrderBreakdown;
use Siren\Inbound\Core\Models\OrderCouponCodes;
use Siren\Inbound\Core\Models\OrderCustomer;
use Siren\Inbound\Core\Models\OrderLineItems;
use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Inbound\Core\Models\ProductRecordMapping;
use Siren\Inbound\Core\Models\StoreCouponPaths;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Models\RefundCoverage;
use Siren\Inbound\Core\Models\SignatureScheme;
use Siren\Inbound\Core\Models\SourceDefinition;
use Siren\Inbound\Core\Models\StorefrontAttribution;

/**
 * The Stripe integration expressed purely as a recipe.
 *
 * This is the proof that the generic engine reproduces the original bespoke
 * ~480-line Stripe strategy with configuration alone. Every Stripe edge case
 * becomes a recipe option:
 *
 * - Nested payload root (`data.object`) and body-carried event type (`type`).
 * - Timestamped-HMAC signature (`t`/`v1`, 5-minute tolerance).
 * - `checkout.session.completed` guarded by `payment_status=paid` → sale, amount
 *   `amount_total` in minor units with the zero-decimal currency list, external-id
 *   candidates `payment_intent`→`invoice`→`id`, attribution `client_reference_id`→
 *   `metadata.siren_tracking_id`, customer `customer` (remembered for renewals).
 *   The order is recorded as typed lines: `amount_subtotal` as merchandise
 *   before discounts, and `total_details.amount_discount`, `amount_shipping`,
 *   and `amount_tax` as the discount, shipping, and tax lines. Checkout does not
 *   put line items on the event unless the sender expanded them, so the
 *   merchandise is usually one product line. Inclusive tax rates leave the
 *   tax inside `amount_subtotal`, which the breakdown notices and takes out.
 * - `checkout.session.async_payment_succeeded`, guarded the same way, is the
 *   same sale for a bank debit such as ACH or SEPA. Checkout reports those
 *   sessions completed while the money is still on its way, with
 *   `payment_status=unpaid`, which the guard on the first event leaves out,
 *   and sends this event once the payment clears. Both events name the same
 *   payment, so a session reported paid by both is recorded once.
 *   `checkout.session.async_payment_failed` needs no mapping, because a
 *   session that never paid was never recorded.
 * - A Checkout Session that starts a subscription carries its id in
 *   `subscription`, and the sale is remembered under it.
 * - Each of a Checkout Session's `discounts` is raised as a coupon use. A
 *   webhook names a discount by its promotion code's id (`promo_...`) and its
 *   coupon's id, not by the code the shopper typed, which only an expanded
 *   promotion code carries. Every name is read, and the first one a
 *   collaborator holds is the code, so a merchant binds the promotion code
 *   id, or the coupon id when each collaborator has a coupon of their own.
 *   `source.coupon` is read too, for a discount that names its coupon there.
 * - `invoice.paid` guarded by `billing_reason=subscription_cycle` → renewal of
 *   the sale that started the subscription, read from `subscription` (or
 *   `parent.subscription_details.subscription` from API version 2025-03-31),
 *   as a WooCommerce Subscriptions renewal renews its first order on
 *   WordPress. When that sale is not on record, the renewal is attributed via
 *   the remembered customer mapping as a sale. External-id `id`→`payment_intent`. The lines
 *   are `subtotal_excluding_tax` (or `subtotal`) as merchandise, `tax` (or the
 *   sum of `total_taxes`, which replaced it in API version 2025-03-31), and the
 *   shipping cost, adding up to `amount_paid`, the amount the renewal earned
 *   on before. An invoice-level discount, and any customer balance or credit
 *   note that paid part of the invoice, is the gap between them and becomes the
 *   discount line. The invoice's own `lines` become the product lines, with
 *   their Stripe product ids. Each counts as one unit at its line amount,
 *   because an invoice line's quantity can be metered usage, such as 48,000
 *   API calls, which a fixed-per-product program must not pay for one by one.
 * - `charge.refunded` → refund; external-id candidates `invoice`→`payment_intent`→`id`.
 *   The sale is reversed only when Stripe's `refunded` flag is true, which it
 *   sets once the whole charge is refunded, or `amount_refunded` reaches
 *   `amount_captured`. A partial refund is recorded on the transaction, and
 *   the rewards that were not paid out are recalculated. `amount_refunded`
 *   is a running total, so only what is new is recorded.
 * - `invoice_payment.paid` → alias. From API version 2025-03-31, a charge no
 *   longer carries the `invoice` it paid, only its `payment_intent`, and an
 *   invoice no longer carries the `payment_intent` that paid it either, so a
 *   renewal recorded under its invoice id (or a Checkout sale that fell back
 *   to one, for want of a `payment_intent` on the session) could never be
 *   found from its eventual `charge.refunded`. `invoice_payment.paid` is the
 *   one event that still names both: its `invoice` is the id the order was
 *   recorded under, and `payment.payment_intent` is the id the refund will
 *   carry. The order found under `invoice` is remembered under that payment
 *   intent id too, so the refund's external-id candidates resolve it either
 *   way. Stripe does not send events in order, so this event can arrive
 *   before the `invoice.paid` or `checkout.session.completed` that records
 *   the order. The alias is then kept and applied when the order is recorded
 *   ({@see \Siren\Inbound\Service\Services\PendingOrderAliasService}). It
 *   is still answered with 200, because most invoices are never recorded.
 * - Every event carries `livemode` (false in Stripe test mode and sandboxes),
 *   which lets the source run a separate test connection.
 *
 * Attribution. A merchant's website records the referral visit with the
 * website tracking script, which calls the storefront visit endpoint and
 * keeps the signed visit token in a first-party cookie. The script adds the
 * token to every Stripe Payment Link and buy button on the page as
 * `client_reference_id`, which Stripe copies onto the Checkout Session. A
 * merchant who creates Checkout Sessions on their own server reads the cookie
 * and passes it as `client_reference_id` or `metadata.siren_tracking_id`.
 * Either path takes a token this org signed. Both also take a bare
 * opportunity id, as they always have, so server-side integrations that pass
 * the id they got from the API keep crediting affiliates.
 *
 * @see https://docs.stripe.com/currencies#zero-decimal
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 */
final class StripeSourceDefinition
{
    public const SLUG = 'stripe';

    /** The Checkout Session field the website tracking script fills with the visit token. */
    public const TRACKING_ATTRIBUTE = 'client_reference_id';

    /**
     * The names a Checkout Session discount goes by, best first: the code the
     * shopper typed when the promotion code is expanded, the promotion code's
     * id, then the coupon's id.
     *
     * @var list<string>
     */
    public const DISCOUNT_CODE_PATHS = [
        'promotion_code.code',
        'promotion_code',
        'promotion_code.id',
        'coupon',
        'coupon.id',
        'source.coupon',
        'source.coupon.id',
    ];

    /** The Checkout Session metadata key a merchant's server may pass the visit token in instead. */
    public const TRACKING_METADATA_PATH = 'metadata.siren_tracking_id';

    /**
     * Currencies Stripe expresses in whole units rather than minor units.
     *
     * @see https://docs.stripe.com/currencies#zero-decimal
     */
    private const ZERO_DECIMAL_CURRENCIES = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
        'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    /**
     * Builds the Stripe source definition.
     *
     * @return SourceDefinition
     */
    public function definition(): SourceDefinition
    {
        return (new SourceDefinition(
            self::SLUG,
            'data.object',
            SignatureScheme::timestampedHmac('Stripe-Signature'),
            'type',
            null,
            [
                self::checkoutSale('checkout.session.completed'),
                self::checkoutSale('checkout.session.async_payment_succeeded'),
                OutcomeMapping::renewal(
                    'invoice.paid',
                    'amount_paid',
                    OutcomeMapping::AMOUNT_MINOR,
                    'currency',
                    ['id', 'payment_intent'],
                    'customer',
                    [['path' => 'billing_reason', 'equals' => 'subscription_cycle']],
                    self::ZERO_DECIMAL_CURRENCIES
                )->withCustomer(new OrderCustomer(['customer_email'], ['customer_name']))->withSubscription(['subscription', 'parent.subscription_details.subscription'])->withBreakdown(new OrderBreakdown(
                    [PayloadAmount::at('subtotal_excluding_tax'), PayloadAmount::at('subtotal')],
                    false,
                    [],
                    [PayloadAmount::at('shipping_cost.amount_subtotal'), PayloadAmount::at('amount_shipping')],
                    [PayloadAmount::at('tax'), PayloadAmount::sumOf('total_taxes', 'amount')],
                    [],
                    null,
                    [],
                    false,
                    new OrderLineItems(
                        'lines.data',
                        'amount',
                        false,
                        null,
                        ['pricing.price_details.product', 'price.product', 'plan.product'],
                        ['pricing.price_details.price', 'price.id', 'plan.id'],
                        'id',
                        ['description'],
                        null,
                        [],
                        [
                            PayloadAmount::sumOf('taxes', 'amount', [['path' => 'tax_behavior', 'equals' => 'inclusive']]),
                            PayloadAmount::sumOf('tax_amounts', 'amount', [['path' => 'inclusive', 'equals' => true]]),
                        ]
                    )
                )),
                // A promotion code made or changed, so Siren's coupon records
                // hold its typed code and its promo id, and a sale that names
                // either finds the same coupon. Stripe has no deletion event
                // for promotion codes, and an inactive one stays listed.
                OutcomeMapping::storeCoupon('promotion_code.created', new StoreCouponPaths(StoreCouponPaths::CREATED, 'id', 'code', 'id', 'created')),
                OutcomeMapping::storeCoupon('promotion_code.updated', new StoreCouponPaths(StoreCouponPaths::UPDATED, 'id', 'code', 'id', 'created')),
                OutcomeMapping::refund(
                    'charge.refunded',
                    ['invoice', 'payment_intent', 'id']
                )->withRefundCoverage(new RefundCoverage(
                    [PayloadAmount::at('amount_refunded')],
                    OutcomeMapping::AMOUNT_MINOR,
                    [PayloadAmount::at('amount_captured'), PayloadAmount::at('amount')],
                    'currency',
                    self::ZERO_DECIMAL_CURRENCIES,
                    wholeRefundFlagPath: 'refunded',
                    // The newest refund on the charge, on API versions that
                    // still list them. The amount is the running total
                    // refunded on the charge, so only what is new is recorded.
                    refundIdPath: 'refunds.data.0.id',
                    cumulative: true
                )),
                OutcomeMapping::alias(
                    'invoice_payment.paid',
                    ['invoice'],
                    'payment.payment_intent',
                    [['path' => 'status', 'equals' => 'paid']]
                ),
            ],
            'livemode',
            'id',
            // No checkout claims and no landing URL: the token rides on the
            // Checkout Session itself. Bare ids stay trusted on these paths,
            // as they were before the storefront existed.
            new StorefrontAttribution(self::TRACKING_ATTRIBUTE, null, null, null, true)
        ))->withProductMappings([
            // A Product object carries its id (`prod_…`), its name, whether
            // it is active, and when it last changed. A deleted one carries
            // its id, which is all Siren keeps.
            ProductRecordMapping::saved('product.created', ProductRecordMapping::CREATED, 'id', ['name'], 'active', [true], 'updated'),
            ProductRecordMapping::saved('product.updated', ProductRecordMapping::UPDATED, 'id', ['name'], 'active', [true], 'updated'),
            ProductRecordMapping::deleted('product.deleted', 'id'),
        ]);
    }

    /**
     * A paid Checkout Session, recorded as a sale.
     *
     * Every event that reports a session paid is mapped the same way.
     *
     * @param string $type The Checkout Session event.
     * @return OutcomeMapping
     */
    private static function checkoutSale(string $type): OutcomeMapping
    {
        return OutcomeMapping::sale(
            $type,
            'amount_total',
            OutcomeMapping::AMOUNT_MINOR,
            'currency',
            ['payment_intent', 'invoice', 'id'],
            [self::TRACKING_ATTRIBUTE, self::TRACKING_METADATA_PATH],
            'customer',
            [['path' => 'payment_status', 'equals' => 'paid']],
            self::ZERO_DECIMAL_CURRENCIES
        )->withBreakdown(new OrderBreakdown(
            [PayloadAmount::at('amount_subtotal')],
            false,
            [PayloadAmount::at('total_details.amount_discount')],
            [PayloadAmount::at('total_details.amount_shipping'), PayloadAmount::at('shipping_cost.amount_total')],
            [PayloadAmount::at('total_details.amount_tax')],
            [],
            null,
            [],
            true,
            new OrderLineItems(
                'line_items.data',
                'amount_subtotal',
                false,
                'quantity',
                ['price.product'],
                ['price.id'],
                'id',
                ['description', 'price.nickname']
            )
        ))->withSubscription(['subscription'])
            ->withCouponCodes(new OrderCouponCodes('discounts', self::DISCOUNT_CODE_PATHS))
            // A guest checkout may have no `customer`, so the email names them.
            ->withCustomer(new OrderCustomer(['customer_details.email', 'customer_email'], ['customer_details.name']));
    }
}
