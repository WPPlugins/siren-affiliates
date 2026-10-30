<?php

namespace Siren\Inbound\Core\Models;

/**
 * One event-type → Siren-outcome rule inside a {@see SourceDefinition}.
 *
 * Pure data. An event mapping says: when a payload's event type equals
 * {@see self::getWhenType()} and every guard passes, produce a sale, renewal,
 * or refund, reading amount/currency/external-id/attribution/customer from the
 * declared field paths. The three outcomes mirror the commerce pattern every
 * billing webhook shares:
 *
 * - `sale` — a paid order attributed via the tracking id on the payload.
 * - `renewal` — a paid subscription cycle. When the mapping names where the
 *   subscription id sits ({@see self::withSubscription()}), and the sale that
 *   started the subscription was recorded, the cycle renews that sale, as a
 *   WooCommerce Subscriptions renewal does on WordPress. Otherwise it is a
 *   paid order attributed via the remembered customer→opportunity mapping
 *   (subscription cycles carry no tracking id).
 * - `refund` — resolves the original transaction by external-id candidate and
 *   cancels its conversion.
 * - `alias` — finds an already-recorded order by external-id candidate and
 *   remembers it under one more id, read from {@see self::getAliasIdPath()}.
 *   For a platform whose payloads name an order under different ids at
 *   different times (Siren\Vendor\Stripe's invoice id on `invoice.paid`, its payment
 *   intent id on `charge.refunded`), this keeps a later lookup from missing
 *   the order it has already recorded. An alias that arrives before its
 *   order is kept until the order is recorded.
 *
 * Amounts are normalized to Siren's minor-unit ("cents") convention using
 * {@see self::getAmountFormat()}: `minor` means the value already arrives in
 * minor units (Stripe), `decimal` means a human decimal string/number that must
 * be scaled (Shopify "49.99"). Zero-decimal currencies are handled through
 * {@see self::getZeroDecimalCurrencies()} for the minor format.
 *
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 * @see \Siren\Inbound\Core\Interfaces\CommerceMappingService
 */
final class OutcomeMapping
{
    public const OUTCOME_SALE = 'sale';
    public const OUTCOME_RENEWAL = 'renewal';
    public const OUTCOME_REFUND = 'refund';
    public const OUTCOME_ALIAS = 'alias';
    /** A store coupon was made or changed, such as a Stripe promotion code. */
    public const OUTCOME_COUPON = 'coupon';

    public const AMOUNT_MINOR = 'minor';
    public const AMOUNT_DECIMAL = 'decimal';

    private string $outcome;
    private string $whenType;

    /** @var array<int, array{path: string, equals: mixed}> */
    private array $guards;

    private ?string $amountPath;
    private string $amountFormat;
    private ?string $currencyPath;

    /** @var string[] */
    private array $zeroDecimalCurrencies;

    /** @var string[] */
    private array $externalIdPaths;

    /** @var string[] */
    private array $attributionPaths;

    private ?string $customerIdPath;

    private ?OrderBreakdown $breakdown = null;

    private ?RefundCoverage $refundCoverage = null;

    /** @var string[] */
    private array $subscriptionIdPaths = [];

    private ?string $aliasIdPath;
    private ?OrderCouponCodes $couponCodes = null;

    private ?StoreCouponPaths $storeCoupon = null;
    private ?OrderCustomer $customer = null;

    /**
     * @param string $outcome One of the OUTCOME_* constants.
     * @param string $whenType The event type this mapping fires on.
     * @param array<int, array{path: string, equals: mixed}> $guards Field equality guards.
     * @param string|null $amountPath Path to the order amount (null for refunds and aliases).
     * @param string $amountFormat One of the AMOUNT_* constants.
     * @param string|null $currencyPath Path to the currency code, if any.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes (minor format).
     * @param string[] $externalIdPaths Ordered external-id candidate paths.
     * @param string[] $attributionPaths Ordered tracking-id candidate paths (sale).
     * @param string|null $customerIdPath Path to the customer id (renewal + remember).
     * @param string|null $aliasIdPath Path to the other id an alias mapping remembers the order under.
     */
    private function __construct(
        string  $outcome,
        string  $whenType,
        array   $guards,
        ?string $amountPath,
        string  $amountFormat,
        ?string $currencyPath,
        array   $zeroDecimalCurrencies,
        array   $externalIdPaths,
        array   $attributionPaths,
        ?string $customerIdPath,
        ?string $aliasIdPath = null
    ) {
        $this->outcome = $outcome;
        $this->whenType = $whenType;
        $this->guards = $guards;
        $this->amountPath = $amountPath;
        $this->amountFormat = $amountFormat;
        $this->currencyPath = $currencyPath;
        $this->zeroDecimalCurrencies = $zeroDecimalCurrencies;
        $this->externalIdPaths = $externalIdPaths;
        $this->attributionPaths = $attributionPaths;
        $this->customerIdPath = $customerIdPath;
        $this->aliasIdPath = $aliasIdPath;
    }

    /**
     * Declares a sale mapping (paid order attributed via a tracking id).
     *
     * @param string $whenType The event type that triggers the sale.
     * @param string $amountPath Path to the order total.
     * @param string $amountFormat One of the AMOUNT_* constants.
     * @param string|null $currencyPath Path to the currency code, if any.
     * @param string[] $externalIdPaths Ordered external-id candidate paths.
     * @param string[] $attributionPaths Ordered tracking-id candidate paths.
     * @param string|null $customerIdPath Path to the customer id (to remember for renewals).
     * @param array<int, array{path: string, equals: mixed}> $guards Field equality guards.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes (minor format).
     * @return self
     */
    public static function sale(
        string  $whenType,
        string  $amountPath,
        string  $amountFormat,
        ?string $currencyPath,
        array   $externalIdPaths,
        array   $attributionPaths,
        ?string $customerIdPath = null,
        array   $guards = [],
        array   $zeroDecimalCurrencies = []
    ): self {
        return new self(
            self::OUTCOME_SALE,
            $whenType,
            $guards,
            $amountPath,
            $amountFormat,
            $currencyPath,
            $zeroDecimalCurrencies,
            $externalIdPaths,
            $attributionPaths,
            $customerIdPath
        );
    }

    /**
     * Declares a renewal mapping (paid order attributed via customer mapping).
     *
     * @param string $whenType The event type that triggers the renewal.
     * @param string $amountPath Path to the order total.
     * @param string $amountFormat One of the AMOUNT_* constants.
     * @param string|null $currencyPath Path to the currency code, if any.
     * @param string[] $externalIdPaths Ordered external-id candidate paths.
     * @param string $customerIdPath Path to the customer id used to resolve attribution.
     * @param array<int, array{path: string, equals: mixed}> $guards Field equality guards.
     * @param string[] $zeroDecimalCurrencies Zero-decimal currency codes (minor format).
     * @return self
     */
    public static function renewal(
        string  $whenType,
        string  $amountPath,
        string  $amountFormat,
        ?string $currencyPath,
        array   $externalIdPaths,
        string  $customerIdPath,
        array   $guards = [],
        array   $zeroDecimalCurrencies = []
    ): self {
        return new self(
            self::OUTCOME_RENEWAL,
            $whenType,
            $guards,
            $amountPath,
            $amountFormat,
            $currencyPath,
            $zeroDecimalCurrencies,
            $externalIdPaths,
            [],
            $customerIdPath
        );
    }

    /**
     * Declares a refund mapping (resolves the original transaction by external id).
     *
     * @param string $whenType The event type that triggers the refund.
     * @param string[] $externalIdPaths Ordered external-id candidate paths.
     * @param array<int, array{path: string, equals: mixed}> $guards Field equality guards.
     * @return self
     */
    public static function refund(
        string $whenType,
        array  $externalIdPaths,
        array  $guards = []
    ): self {
        return new self(
            self::OUTCOME_REFUND,
            $whenType,
            $guards,
            null,
            self::AMOUNT_MINOR,
            null,
            [],
            $externalIdPaths,
            [],
            null
        );
    }

    /**
     * Declares an alias mapping (remembers an already-recorded order under one more id).
     *
     * @param string $whenType The event type that triggers the alias.
     * @param string[] $externalIdPaths Ordered candidate paths for the order's already-recorded id.
     * @param string $aliasIdPath Path to the other id to remember the order under.
     * @param array<int, array{path: string, equals: mixed}> $guards Field equality guards.
     * @return self
     */
    public static function alias(
        string $whenType,
        array  $externalIdPaths,
        string $aliasIdPath,
        array  $guards = []
    ): self {
        return new self(
            self::OUTCOME_ALIAS,
            $whenType,
            $guards,
            null,
            self::AMOUNT_MINOR,
            null,
            [],
            $externalIdPaths,
            [],
            null,
            $aliasIdPath
        );
    }

    /**
     * Maps a store coupon webhook, such as Stripe's `promotion_code.created`,
     * to Siren's coupon events, so the source's coupons reach Siren's coupon
     * records the way a WordPress store's saves do.
     *
     * @param string $whenType The event type.
     * @param StoreCouponPaths $paths Where the coupon sits in the payload.
     */
    public static function storeCoupon(string $whenType, StoreCouponPaths $paths): self
    {
        $mapping = new self(self::OUTCOME_COUPON, $whenType, [], null, self::AMOUNT_MINOR, null, [], [], [], null);
        $mapping->storeCoupon = $paths;

        return $mapping;
    }

    public function getStoreCoupon(): ?StoreCouponPaths
    {
        return $this->storeCoupon;
    }

    /**
     * Returns a copy of this sale or renewal mapping that splits the order into typed lines.
     *
     * @param OrderBreakdown $breakdown Where the order's parts sit in the payload.
     * @return self
     */
    public function withBreakdown(OrderBreakdown $breakdown): self
    {
        $copy = clone $this;
        $copy->breakdown = $breakdown;

        return $copy;
    }

    /**
     * Returns a copy of this refund mapping that reverses only refunds of the whole order.
     *
     * @param RefundCoverage $coverage How to tell a whole refund from a partial one.
     * @return self
     */
    public function withRefundCoverage(RefundCoverage $coverage): self
    {
        $copy = clone $this;
        $copy->refundCoverage = $coverage;

        return $copy;
    }

    /**
     * Returns a copy of this sale or renewal mapping that knows where the subscription id sits.
     *
     * A sale that starts a subscription is remembered under that id, so the
     * subscription's renewals can renew it.
     *
     * @param string[] $paths Ordered subscription-id candidate paths.
     * @return self
     */
    public function withSubscription(array $paths): self
    {
        $copy = clone $this;
        $copy->subscriptionIdPaths = array_values($paths);

        return $copy;
    }

    /**
     * @return string[] The ordered subscription-id candidate paths. Empty when the mapping declares none.
     */
    public function getSubscriptionIdPaths(): array
    {
        return $this->subscriptionIdPaths;
    }

    /**
     * Returns a copy of this sale mapping that knows where the order's coupon codes sit.
     *
     * Each code is raised as a coupon use on the sale's opportunity, as a
     * coupon applied at a WooCommerce or EDD checkout is on WordPress, so a
     * collaborator bound to the code is engaged before the sale is recorded.
     *
     * @param OrderCouponCodes $codes Where the discounts sit and the paths that name each one.
     * @return self
     */
    public function withCouponCodes(OrderCouponCodes $codes): self
    {
        $copy = clone $this;
        $copy->couponCodes = $codes;

        return $copy;
    }

    /**
     * @return OrderCouponCodes|null Where the order's coupon codes sit, or null when the mapping reads none.
     */
    /**
     * The same mapping, reading the shopper's email and name too, so a
     * referred shopper becomes a customer.
     */
    public function withCustomer(OrderCustomer $customer): self
    {
        $copy = clone $this;
        $copy->customer = $customer;

        return $copy;
    }

    public function getCustomer(): ?OrderCustomer
    {
        return $this->customer;
    }

    public function getCouponCodes(): ?OrderCouponCodes
    {
        return $this->couponCodes;
    }

    /**
     * @return OrderBreakdown|null How the order splits into typed lines, if declared.
     */
    public function getBreakdown(): ?OrderBreakdown
    {
        return $this->breakdown;
    }

    /**
     * @return RefundCoverage|null How to tell a whole refund from a partial one, if declared.
     */
    public function getRefundCoverage(): ?RefundCoverage
    {
        return $this->refundCoverage;
    }

    /**
     * @return string One of the OUTCOME_* constants.
     */
    public function getOutcome(): string
    {
        return $this->outcome;
    }

    /**
     * @return string The event type this mapping fires on.
     */
    public function getWhenType(): string
    {
        return $this->whenType;
    }

    /**
     * @return array<int, array{path: string, equals: mixed}> The field equality guards.
     */
    public function getGuards(): array
    {
        return $this->guards;
    }

    /**
     * @return string|null The order-amount path, or null for refunds.
     */
    public function getAmountPath(): ?string
    {
        return $this->amountPath;
    }

    /**
     * @return string One of the AMOUNT_* constants.
     */
    public function getAmountFormat(): string
    {
        return $this->amountFormat;
    }

    /**
     * @return string|null The currency-code path, if any.
     */
    public function getCurrencyPath(): ?string
    {
        return $this->currencyPath;
    }

    /**
     * @return string[] The zero-decimal currency codes (minor format only).
     */
    public function getZeroDecimalCurrencies(): array
    {
        return $this->zeroDecimalCurrencies;
    }

    /**
     * @return string[] The ordered external-id candidate paths.
     */
    public function getExternalIdPaths(): array
    {
        return $this->externalIdPaths;
    }

    /**
     * @return string[] The ordered tracking-id candidate paths (sale).
     */
    public function getAttributionPaths(): array
    {
        return $this->attributionPaths;
    }

    /**
     * @return string|null The customer-id path (renewal + remember), if any.
     */
    public function getCustomerIdPath(): ?string
    {
        return $this->customerIdPath;
    }

    /**
     * @return string|null The other id path an alias mapping remembers the order under, if any.
     */
    public function getAliasIdPath(): ?string
    {
        return $this->aliasIdPath;
    }
}
