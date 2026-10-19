<?php

namespace Siren\Inbound\Service\Definitions;

use Siren\Inbound\Core\Models\OrderBreakdown;
use Siren\Inbound\Core\Models\OrderLineItems;
use Siren\Inbound\Core\Models\OutcomeMapping;
use Siren\Inbound\Core\Models\PayloadAmount;
use Siren\Inbound\Core\Models\RefundCoverage;
use Siren\Inbound\Core\Models\SignatureScheme;
use Siren\Inbound\Core\Models\SourceDefinition;
use Siren\Inbound\Core\Models\StorefrontAttribution;

/**
 * The Shopify integration expressed purely as a recipe, with no new engine code.
 *
 * Shopify differs from Stripe only in configuration, which is the whole point:
 *
 * - Top-level payload (no data root) and event type in the `X-Shopify-Topic`
 *   header rather than the body.
 * - Raw-body HMAC signature, base64-encoded, header `X-Shopify-Hmac-Sha256`.
 * - `orders/paid` → sale, amount `total_price` as a decimal string, external id
 *   `id`, attribution from the order's cart attributes (see below). The order
 *   is recorded as typed lines: each of `line_items` becomes a product line
 *   at its `price` with its product id, variant id, line id, and SKU, the
 *   gap between those lines and `subtotal_price` (merchandise after
 *   discounts) becomes the discount line, and the shipping actually charged
 *   (`shipping_lines[].discounted_price`) and `total_tax` become the shipping
 *   and tax lines. `total_discounts` is not read, because it also counts
 *   shipping discounts, which the discounted shipping price already shows.
 *   When `taxes_included` is true, each line's and the shipping's tax lines
 *   are taken out so tax is only counted on the tax line. Tips and duties are
 *   left over as an "Other charges" fee line.
 * - `refunds/create` → refund, external id `order_id`. Shopify sends this
 *   for every refund, including partial ones, so the sale is reversed only
 *   when the refund covers the whole order: its successful refund
 *   transactions reach the recorded order total, or it returns every
 *   recorded line item in full along with the money for them. Refund
 *   transactions are in the currency the shopper paid in, so they are put in
 *   the shop's currency first, at the rate the refunded line items' shop and
 *   presentment amounts imply. A partial refund leaves the commission in
 *   place and adds a note to the transaction.
 *
 * Attribution. The storefront snippet writes the shopper's signed visit
 * token (`{opportunityId}.{signature}`) to the cart as the
 * `__siren_tracking_id` cart attribute through `/cart/update.js`. The two
 * leading underscores make it private, so Shopify hides it from the shopper
 * at checkout. Shopify copies cart attributes onto the order, and the
 * `orders/paid` payload carries them in `note_attributes` as a list of
 * `{name, value}` objects. The recipe reads that list by name. It also reads
 * the visible `siren_tracking_id` name that earlier snippets wrote, so stores
 * that pasted one keep crediting affiliates. When an order carries both, the
 * private one wins. A plain name→value map is read too, for senders that
 * flatten the list. A shopper can write any
 * cart attribute, so only a token this org signed counts, never a bare id.
 * Shopify's own `cart_token` is an opaque cart identifier, never a Siren id,
 * so it is not an attribution source. Orders from checkouts that skip the
 * cart are attributed by the checkout pixel's order claim, and as a last
 * resort by the referral parameter on `landing_site`.
 *
 * Native subscriptions on Shopify are app-driven, so renewal is intentionally
 * absent until a subscription app is in scope. `customerIdPath` is declared so
 * the customer→opportunity mapping is remembered now, ready for that day.
 *
 * @see https://shopify.dev/docs/api/webhooks?reference=toml#list-of-topics-orders/paid
 * @see https://shopify.dev/docs/api/ajax/reference/cart
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontVisit
 */
final class ShopifySourceDefinition
{
    public const SLUG = 'shopify';

    /**
     * The cart attribute the storefront snippet writes the tracking id to.
     *
     * Shopify hides cart attributes whose names start with two underscores
     * from the shopper at checkout.
     */
    public const TRACKING_ATTRIBUTE = '__siren_tracking_id';

    /** The visible cart attribute earlier storefront snippets wrote. Still read. */
    public const LEGACY_TRACKING_ATTRIBUTE = 'siren_tracking_id';

    /**
     * Where an `orders/paid` payload can carry the tracking id, in order.
     *
     * The first path that holds a token this org signed wins, so the private
     * attribute comes before the legacy visible one.
     *
     * @var list<string>
     */
    public const ATTRIBUTION_PATHS = [
        'note_attributes[name=' . self::TRACKING_ATTRIBUTE . '].value',
        'note_attributes[name=' . self::LEGACY_TRACKING_ATTRIBUTE . '].value',
        'note_attributes.' . self::TRACKING_ATTRIBUTE,
        'note_attributes.' . self::LEGACY_TRACKING_ATTRIBUTE,
    ];

    /**
     * Builds the Shopify source definition.
     *
     * @return SourceDefinition
     */
    public function definition(): SourceDefinition
    {
        return new SourceDefinition(
            self::SLUG,
            null,
            SignatureScheme::hmacRawBody(
                'X-Shopify-Hmac-Sha256',
                'sha256',
                SignatureScheme::ENCODING_BASE64
            ),
            null,
            'X-Shopify-Topic',
            [
                OutcomeMapping::sale(
                    'orders/paid',
                    'total_price',
                    OutcomeMapping::AMOUNT_DECIMAL,
                    'currency',
                    ['id'],
                    self::ATTRIBUTION_PATHS,
                    'customer.id'
                )->withBreakdown(new OrderBreakdown(
                    [PayloadAmount::at('subtotal_price')],
                    true,
                    [],
                    [
                        PayloadAmount::sumOf('shipping_lines', 'discounted_price'),
                        PayloadAmount::at('total_shipping_price_set.shop_money.amount'),
                    ],
                    [PayloadAmount::at('total_tax')],
                    [],
                    'taxes_included',
                    [PayloadAmount::sumOf('shipping_lines', PayloadAmount::sumOf('tax_lines', 'price'))],
                    false,
                    new OrderLineItems(
                        'line_items',
                        'price',
                        true,
                        'quantity',
                        ['product_id'],
                        ['variant_id'],
                        'id',
                        ['title', 'name'],
                        'sku',
                        [PayloadAmount::sumOf('tax_lines', 'price')]
                    )
                )),
                OutcomeMapping::refund(
                    'refunds/create',
                    ['order_id']
                )->withRefundCoverage(new RefundCoverage(
                    [PayloadAmount::sumOf('transactions', 'amount', [
                        ['path' => 'kind', 'equals' => 'refund'],
                        ['path' => 'status', 'equals' => 'success'],
                    ])],
                    OutcomeMapping::AMOUNT_DECIMAL,
                    [],
                    null,
                    [],
                    'transactions[kind=refund].currency',
                    [
                        'refund_line_items.0.subtotal_set.shop_money.currency_code',
                        'refund_shipping_lines.0.subtotal_amount_set.shop_money.currency_code',
                        'order_adjustments.0.amount_set.shop_money.currency_code',
                        'total_duties_set.shop_money.currency_code',
                    ],
                    'refund_line_items',
                    'line_item_id',
                    'quantity',
                    [PayloadAmount::sumOf('refund_line_items', 'subtotal_set.shop_money.amount')],
                    [PayloadAmount::sumOf('refund_line_items', 'subtotal_set.presentment_money.amount')],
                    'refund_line_items.0.subtotal_set.presentment_money.currency_code'
                )),
            ],
            null,
            null,
            new StorefrontAttribution(
                self::TRACKING_ATTRIBUTE,
                // The checkout pixel reports the total the shopper paid, in
                // the currency they paid in, which is the presentment money.
                'total_price_set.presentment_money.amount',
                'total_price_set.presentment_money.currency_code',
                'landing_site'
            )
        );
    }
}
