<?php

namespace Siren\Inbound\Service\Services;

use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Transactions\Core\Services\TestSaleContext;

/**
 * The mapping types an inbound source's records are kept under, for the
 * Property the request is for.
 *
 * Mappings are keyed by org and type, and every inbound source used to keep
 * its orders, customers, subscriptions and order claims under one type per
 * source: `shopify_order`, `shopify_customer`, and so on. Two Shopify stores in
 * one org would then share them. A Shopify customer id is the platform's, and a
 * custom source can number its orders however it likes, so the second store's
 * order 1042 would read as a repeat of the first's.
 *
 * So each type carries the Property, the way a connected WordPress site's
 * records already do ({@see ForwardedBinding}): `shopify_order@property:7`.
 * Where a request has no Property (a sweep that reads across the org, or a
 * path that predates Properties) the plain type is used, which is what every
 * record was kept under before.
 *
 * A delivery on a store's test-mode connection is recorded while a
 * {@see TestSaleContext} runs. Its records are kept under the store's test
 * integration instead, such as `stripe_test_order@property:7` and
 * `stripe_test@property:7`, so a test order, customer or subscription never
 * matches a live one with the same id, and a live renewal or refund never
 * finds a test sale.
 *
 * Resolve this class from the container, so it reads the same
 * {@see InboundPropertyContext} the auth middleware sets, and the same
 * {@see TestSaleContext} the receiver runs a test delivery in.
 */
class InboundBindingTypes
{
    /**
     * @param TestSaleContext|null $testSales Whether a test delivery is being recorded. The container always supplies it.
     */
    public function __construct(protected InboundPropertyContext $context, protected ?TestSaleContext $testSales = null)
    {
    }

    /**
     * Whether the request records a store's test-mode delivery.
     */
    public function isTest(): bool
    {
        return $this->testSales?->isActive() === true;
    }

    /**
     * The integration a source's records are kept under: the source itself,
     * or its test integration, such as `stripe_test`, while a test delivery
     * is recorded. Store products, coupons and sales name it.
     */
    public function integration(string $sourceSlug): string
    {
        return $this->isTest() ? TestSaleContext::testIntegration($sourceSlug) : $sourceSlug;
    }

    /**
     * Whether a type is one of a source's test-mode types, such as
     * `stripe_test_order@property:7`, whatever the request is for.
     */
    public static function isTestType(string $type, string $sourceSlug): bool
    {
        return str_starts_with(ForwardedBinding::unqualify($type), TestSaleContext::testIntegration($sourceSlug) . '_');
    }

    /**
     * The Property the request is for: the connection's, or null for one
     * from before Properties.
     */
    public function propertyId(): ?int
    {
        return $this->context->propertyId();
    }

    /** The type of a source's orders, such as `shopify_order@property:7`. */
    public function order(string $sourceSlug): string
    {
        return $this->type($sourceSlug, 'order');
    }

    /** The type of a source's customers. */
    public function customer(string $sourceSlug): string
    {
        return $this->type($sourceSlug, 'customer');
    }

    /** The type a subscription's first sale is remembered under. */
    public function subscription(string $sourceSlug): string
    {
        return $this->type($sourceSlug, 'subscription');
    }

    /** The type of the claims a checkout pixel sends for a source's orders. */
    public function orderClaim(string $sourceSlug): string
    {
        return $this->type($sourceSlug, 'order_claim');
    }

    /** The type of a source's products, for product owners. */
    public function product(string $sourceSlug): string
    {
        return $this->type($sourceSlug, 'product');
    }

    /**
     * The source's slug for the request's Property, such as `shopify@property:7`,
     * which is how its product owners are named.
     */
    public function source(string $sourceSlug): string
    {
        return ForwardedBinding::qualify($this->integration($sourceSlug), $this->context->propertyId());
    }

    /**
     * A source's type for a kind of record, qualified by the request's Property.
     */
    public function type(string $sourceSlug, string $kind): string
    {
        return ForwardedBinding::qualify($this->integration($sourceSlug) . '_' . $kind, $this->context->propertyId());
    }

    /**
     * The type for a kind of record in one named Property, whatever the request is for.
     */
    public function typeIn(string $sourceSlug, string $kind, ?int $propertyId): string
    {
        return ForwardedBinding::qualify($this->integration($sourceSlug) . '_' . $kind, $propertyId);
    }
}
