<?php

namespace Siren\Inbound\Core\Models;

/**
 * How a hosted storefront's referral visits reach a paid order. Pure data.
 *
 * Hosted storefronts such as Shopify run no Siren code on the server. The
 * referral visit is recorded from the shopper's browser when they land with
 * an affiliate link, and the opportunity id it returns is kept in the
 * browser's own first-party storage. It then reaches the order by one of
 * three carriers, tried in this order:
 *
 * 1. The cart attribute ({@see self::getAttribute()}). The storefront script
 *    copies the id onto the cart, and the platform copies cart attributes
 *    onto the order. It is read by the sale mapping's attribution paths.
 * 2. An order claim. Checkouts that skip the cart (express checkout buttons)
 *    carry no cart attributes, so a checkout script tells Siren which order
 *    belongs to which opportunity. A claim names the order total, so it only
 *    counts when {@see self::getClaimAmountPath()} and
 *    {@see self::getClaimCurrencyPath()} read the same total off the order.
 * 3. The landing URL ({@see self::getLandingUrlPath()}). When neither carrier
 *    arrived, the referral parameter on the page the shopper first landed on
 *    names the collaborator, and the visit is recorded when the order is.
 *
 * Browser code writes the attribute, and anyone can run browser code, so on
 * a storefront only a visit token the org signed names an opportunity. A
 * source whose attribution fields were already read as bare opportunity ids
 * before it gained a storefront (Stripe, whose merchants pass the id from
 * their own server when they create a Checkout Session) says so with
 * {@see self::trustsServerIds()}, so those integrations keep working. That
 * never applies to a source that started out signed-only, such as Shopify.
 *
 * @see \Siren\Inbound\Core\Models\SourceDefinition::getStorefront()
 * @see \Siren\Inbound\Service\Services\StorefrontAttributionService
 */
final class StorefrontAttribution
{
    private string $attribute;
    private ?string $claimAmountPath;
    private ?string $claimCurrencyPath;
    private ?string $landingUrlPath;
    private bool $serverIdsTrusted;

    /**
     * @param string $attribute The cart attribute the storefront writes the opportunity id to.
     * @param string|null $claimAmountPath Order path to the total a checkout claim must match, or null to take no claims.
     * @param string|null $claimCurrencyPath Order path to the currency of that total.
     * @param string|null $landingUrlPath Order path to the URL the shopper first landed on, or null for no landing fallback.
     * @param bool $serverIdsTrusted Whether the attribution paths also take a bare opportunity id, as they did before the source had a storefront.
     */
    public function __construct(
        string  $attribute,
        ?string $claimAmountPath = null,
        ?string $claimCurrencyPath = null,
        ?string $landingUrlPath = null,
        bool    $serverIdsTrusted = false
    ) {
        $this->serverIdsTrusted = $serverIdsTrusted;
        $this->attribute = $attribute;
        $this->claimAmountPath = $claimAmountPath;
        $this->claimCurrencyPath = $claimCurrencyPath;
        $this->landingUrlPath = $landingUrlPath;
    }

    /**
     * @return string The cart attribute the storefront writes the opportunity id to.
     */
    public function getAttribute(): string
    {
        return $this->attribute;
    }

    /**
     * @return bool Whether the source takes order claims from a checkout script.
     */
    public function takesClaims(): bool
    {
        return $this->claimAmountPath !== null && $this->claimCurrencyPath !== null;
    }

    /**
     * @return string|null Order path to the decimal total a claim must match.
     */
    public function getClaimAmountPath(): ?string
    {
        return $this->claimAmountPath;
    }

    /**
     * @return string|null Order path to the currency of that total.
     */
    public function getClaimCurrencyPath(): ?string
    {
        return $this->claimCurrencyPath;
    }

    /**
     * @return string|null Order path to the URL the shopper first landed on.
     */
    public function getLandingUrlPath(): ?string
    {
        return $this->landingUrlPath;
    }

    /**
     * Whether the sale mapping's attribution paths also take a bare opportunity id.
     *
     * Only true for a source that read bare ids from those paths before it
     * had a storefront, so adding the storefront did not take away what its
     * merchants' servers already send. A signed visit token is always tried
     * first.
     *
     * @return bool
     */
    public function trustsServerIds(): bool
    {
        return $this->serverIdsTrusted;
    }
}
