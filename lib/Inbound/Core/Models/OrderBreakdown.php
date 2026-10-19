<?php

namespace Siren\Inbound\Core\Models;

/**
 * How a paid order's payload splits into typed transaction lines.
 *
 * Pure data, declared once per sale or renewal mapping in a source
 * definition. It names where the merchandise, discount, shipping, and tax
 * amounts live, so the order is recorded the way the WooCommerce integration
 * records it on WordPress: product lines, a negative discount line, a shipping
 * line, and a tax line. Programs count product lines and discounts by
 * default, and count shipping and tax only when their include-shipping and
 * include-taxes options are on.
 *
 * Every amount is a list of {@see PayloadAmount} candidates. The first one the
 * payload carries wins.
 *
 * - Merchandise is the order's item total, either before discounts (Stripe
 *   `amount_subtotal`) or after them (Shopify `subtotal_price`), as
 *   {@see self::isMerchandiseAfterDiscounts()} says.
 * - Discount is the order discount as a positive number. When none is
 *   declared, the gap between the item lines and the merchandise is the
 *   discount.
 * - Total is what the customer paid. When none is declared, the mapping's
 *   amount is used. The lines always add up to it: an unexplained surplus
 *   becomes an "Other charges" fee line, and an unexplained shortfall is added
 *   to the discount line.
 *
 * Tax inside prices is handled two ways. A taxes-included flag (Shopify
 * `taxes_included`) takes the order's tax out of the merchandise and shipping.
 * Without a flag, {@see self::detectsIncludedTax()} lets the builder notice a
 * shortfall no larger than the tax, which is what prices that include tax
 * produce (Stripe Checkout with inclusive tax rates).
 *
 * @see \Siren\Inbound\Service\Services\OrderLinesBuilder
 * @see \Siren\WordPress\Extensions\WooCommerce\Adapters\OrderToTransactionDetailsAdapter
 */
final class OrderBreakdown
{
    /** @var PayloadAmount[] */
    private array $merchandise;

    private bool $merchandiseAfterDiscounts;

    /** @var PayloadAmount[] */
    private array $discount;

    /** @var PayloadAmount[] */
    private array $shipping;

    /** @var PayloadAmount[] */
    private array $tax;

    /** @var PayloadAmount[] */
    private array $total;

    private ?string $taxesIncludedPath;

    /** @var PayloadAmount[] */
    private array $shippingTax;

    private bool $detectsIncludedTax;

    private ?OrderLineItems $lineItems;

    /**
     * @param PayloadAmount[] $merchandise Candidates for the item total.
     * @param bool $merchandiseAfterDiscounts Whether the item total already has discounts taken off.
     * @param PayloadAmount[] $discount Candidates for the order discount, as a positive number.
     * @param PayloadAmount[] $shipping Candidates for the shipping charged.
     * @param PayloadAmount[] $tax Candidates for the tax charged.
     * @param PayloadAmount[] $total Candidates for what the customer paid. Empty means the mapping's amount.
     * @param string|null $taxesIncludedPath A boolean field that says prices include tax.
     * @param PayloadAmount[] $shippingTax Candidates for the tax inside shipping, used when prices include tax.
     * @param bool $detectsIncludedTax Whether a shortfall no larger than the tax means prices include tax.
     * @param OrderLineItems|null $lineItems Where the product lines are, when the payload carries them.
     */
    public function __construct(
        array           $merchandise,
        bool            $merchandiseAfterDiscounts = false,
        array           $discount = [],
        array           $shipping = [],
        array           $tax = [],
        array           $total = [],
        ?string         $taxesIncludedPath = null,
        array           $shippingTax = [],
        bool            $detectsIncludedTax = false,
        ?OrderLineItems $lineItems = null
    ) {
        $this->merchandise = $merchandise;
        $this->merchandiseAfterDiscounts = $merchandiseAfterDiscounts;
        $this->discount = $discount;
        $this->shipping = $shipping;
        $this->tax = $tax;
        $this->total = $total;
        $this->taxesIncludedPath = $taxesIncludedPath;
        $this->shippingTax = $shippingTax;
        $this->detectsIncludedTax = $detectsIncludedTax;
        $this->lineItems = $lineItems;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getMerchandise(): array
    {
        return $this->merchandise;
    }

    public function isMerchandiseAfterDiscounts(): bool
    {
        return $this->merchandiseAfterDiscounts;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getDiscount(): array
    {
        return $this->discount;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getShipping(): array
    {
        return $this->shipping;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getTax(): array
    {
        return $this->tax;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getTotal(): array
    {
        return $this->total;
    }

    public function getTaxesIncludedPath(): ?string
    {
        return $this->taxesIncludedPath;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getShippingTax(): array
    {
        return $this->shippingTax;
    }

    public function detectsIncludedTax(): bool
    {
        return $this->detectsIncludedTax;
    }

    public function getLineItems(): ?OrderLineItems
    {
        return $this->lineItems;
    }
}
