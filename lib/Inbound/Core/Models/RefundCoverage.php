<?php

namespace Siren\Inbound\Core\Models;

/**
 * How to tell a refund of the whole order from a partial refund.
 *
 * Pure data, declared on a refund mapping. A refund reverses the commission
 * only when it covers the whole order, the way the WooCommerce integration
 * reverses only when an order's status becomes refunded, cancelled, or
 * failed. A partial refund is written on the transaction as refund lines, and
 * the sale's rewards are worked out again from them.
 *
 * A refund covers the whole order when either test passes:
 *
 * - Money. The refunded amount is at least the order amount. The order
 *   amount comes from the payload when it carries one (Stripe charges carry
 *   `amount_captured`), otherwise from the lines Siren recorded for the sale.
 * - Items. Every product line Siren recorded for the sale names a platform
 *   line id, the refund returns at least the recorded quantity of each, and
 *   the money returned covers the merchandise (the item and discount lines).
 *   A refund that returns every item but little or no money, such as a
 *   restock without a refund or a return less a restocking fee, is partial.
 *
 * Currency. When currency paths are declared, the refund is compared with
 * the recorded order only in the order's currency. A refund paid in the
 * shopper's currency (Shopify multi-currency orders) is converted with the
 * rate its own refunded items imply: their value in the order's currency
 * over their value in the refund's currency. A converted amount within half
 * a percent of the target counts as reaching it, to absorb the rounding of
 * the conversion. When the refund cannot be put in the order's currency, the
 * money test is skipped, and the items test needs only some money returned.
 *
 * A platform that marks a refund of the whole order itself (Stripe sets a
 * charge's `refunded` to true only then) can name that flag, which settles
 * it before either test.
 *
 * Anything less, or a refund whose amount cannot be read, is partial. That is
 * the safe reading: only what the refund gave back comes off the rewards, and
 * a refund whose amount cannot be read changes nothing but a note.
 *
 * The mapping can also name the refund's own id, the money refunded for each
 * refunded item, and whether the refunded amount is a running total, so the
 * refund is written on the transaction line by line and only once.
 *
 * @see \Siren\Inbound\Service\Services\RefundCoverageResolver
 */
final class RefundCoverage
{
    /** @var PayloadAmount[] */
    private array $refunded;

    /** @var PayloadAmount[] */
    private array $orderAmount;

    private string $amountFormat;
    private ?string $currencyPath;

    /** @var string[] */
    private array $zeroDecimalCurrencies;

    private ?string $refundCurrencyPath;

    /** @var string[] */
    private array $orderCurrencyPaths;

    private ?string $refundedItemsPath;
    private ?string $refundedLineIdPath;
    private ?string $refundedQuantityPath;

    /** @var PayloadAmount[] */
    private array $refundedItemsInOrderCurrency;

    /** @var PayloadAmount[] */
    private array $refundedItemsInRefundCurrency;

    private ?string $refundedItemsCurrencyPath;

    private ?string $wholeRefundFlagPath;

    private ?string $refundIdPath;

    private ?string $refundedLineAmountPath;

    private bool $cumulative;

    /**
     * @param PayloadAmount[] $refunded Candidates for the amount refunded.
     * @param string $amountFormat One of the OutcomeMapping::AMOUNT_* constants.
     * @param PayloadAmount[] $orderAmount Candidates for the order amount. Empty means the recorded lines.
     * @param string|null $currencyPath The currency of the amounts, for zero-decimal scaling.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes (minor format).
     * @param string|null $refundCurrencyPath The currency the refund was paid in.
     * @param string[] $orderCurrencyPaths Candidates for the currency the order was recorded in.
     * @param string|null $refundedItemsPath The list of refunded line items.
     * @param string|null $refundedLineIdPath The platform line id on each refunded item.
     * @param string|null $refundedQuantityPath The refunded quantity on each refunded item.
     * @param PayloadAmount[] $refundedItemsInOrderCurrency The refunded items' value in the order's currency, for the conversion rate.
     * @param PayloadAmount[] $refundedItemsInRefundCurrency The same items' value in the refund's currency.
     * @param string|null $refundedItemsCurrencyPath The currency of that second value, which must be the refund's.
     * @param string|null $wholeRefundFlagPath A boolean the platform sets to true only when the whole order is refunded.
     * @param string|null $refundIdPath The platform's id for the refund, so a redelivered refund is recorded once.
     * @param string|null $refundedLineAmountPath On each refunded item, the money refunded for it, in the order's currency and the mapping's amount format.
     * @param bool $cumulative Whether the refunded amount is the running total refunded on the order so far, as Stripe's `amount_refunded` is.
     */
    public function __construct(
        array   $refunded,
        string  $amountFormat,
        array   $orderAmount = [],
        ?string $currencyPath = null,
        array   $zeroDecimalCurrencies = [],
        ?string $refundCurrencyPath = null,
        array   $orderCurrencyPaths = [],
        ?string $refundedItemsPath = null,
        ?string $refundedLineIdPath = null,
        ?string $refundedQuantityPath = null,
        array   $refundedItemsInOrderCurrency = [],
        array   $refundedItemsInRefundCurrency = [],
        ?string $refundedItemsCurrencyPath = null,
        ?string $wholeRefundFlagPath = null,
        ?string $refundIdPath = null,
        ?string $refundedLineAmountPath = null,
        bool    $cumulative = false
    ) {
        $this->refundIdPath = $refundIdPath;
        $this->refundedLineAmountPath = $refundedLineAmountPath;
        $this->cumulative = $cumulative;
        $this->wholeRefundFlagPath = $wholeRefundFlagPath;
        $this->refundedItemsInOrderCurrency = $refundedItemsInOrderCurrency;
        $this->refundedItemsInRefundCurrency = $refundedItemsInRefundCurrency;
        $this->refundedItemsCurrencyPath = $refundedItemsCurrencyPath;
        $this->refunded = $refunded;
        $this->amountFormat = $amountFormat;
        $this->orderAmount = $orderAmount;
        $this->currencyPath = $currencyPath;
        $this->zeroDecimalCurrencies = $zeroDecimalCurrencies;
        $this->refundCurrencyPath = $refundCurrencyPath;
        $this->orderCurrencyPaths = $orderCurrencyPaths;
        $this->refundedItemsPath = $refundedItemsPath;
        $this->refundedLineIdPath = $refundedLineIdPath;
        $this->refundedQuantityPath = $refundedQuantityPath;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getRefunded(): array
    {
        return $this->refunded;
    }

    public function getAmountFormat(): string
    {
        return $this->amountFormat;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getOrderAmount(): array
    {
        return $this->orderAmount;
    }

    public function getCurrencyPath(): ?string
    {
        return $this->currencyPath;
    }

    /**
     * @return string[]
     */
    public function getZeroDecimalCurrencies(): array
    {
        return $this->zeroDecimalCurrencies;
    }

    public function getRefundCurrencyPath(): ?string
    {
        return $this->refundCurrencyPath;
    }

    /**
     * @return string[]
     */
    public function getOrderCurrencyPaths(): array
    {
        return $this->orderCurrencyPaths;
    }

    public function getRefundedItemsPath(): ?string
    {
        return $this->refundedItemsPath;
    }

    public function getRefundedLineIdPath(): ?string
    {
        return $this->refundedLineIdPath;
    }

    public function getRefundedQuantityPath(): ?string
    {
        return $this->refundedQuantityPath;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getRefundedItemsInOrderCurrency(): array
    {
        return $this->refundedItemsInOrderCurrency;
    }

    /**
     * @return PayloadAmount[]
     */
    public function getRefundedItemsInRefundCurrency(): array
    {
        return $this->refundedItemsInRefundCurrency;
    }

    public function getWholeRefundFlagPath(): ?string
    {
        return $this->wholeRefundFlagPath;
    }

    public function getRefundedItemsCurrencyPath(): ?string
    {
        return $this->refundedItemsCurrencyPath;
    }

    public function getRefundIdPath(): ?string
    {
        return $this->refundIdPath;
    }

    public function getRefundedLineAmountPath(): ?string
    {
        return $this->refundedLineAmountPath;
    }

    public function isCumulative(): bool
    {
        return $this->cumulative;
    }
}
