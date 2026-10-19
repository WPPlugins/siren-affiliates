<?php

namespace Siren\Inbound\Core\Interfaces;

/**
 * Builds the public URL an external platform should deliver webhooks to.
 *
 * Platform-specific: the SaaS implementation builds the URL from the APP_URL
 * environment variable plus the REST namespace; other platforms derive it
 * from their own site URL configuration.
 *
 * @see \Siren\SaaS\Providers\SaaSInboundUrlProvider
 */
interface InboundUrlProvider
{
    /**
     * Gets the absolute inbound webhook URL for the given source and token.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'stripe').
     * @param string $token The per-org endpoint token.
     * @return string The absolute URL (e.g., https://api.example.com/siren/v1/inbound/stripe/{token}).
     */
    public function getInboundUrl(string $sourceSlug, string $token): string;

    /**
     * Gets the absolute public URL of a storefront endpoint.
     *
     * @param string $sourceSlug The inbound source slug (e.g., 'shopify').
     * @param string $storefrontKey The org's public storefront key.
     * @param string $endpoint 'visits' or 'orders'.
     * @return string The absolute URL (e.g., https://api.example.com/siren/v1/storefront/shopify/{key}/visits).
     * @see \Siren\Inbound\Service\Rest\RecordStorefrontVisit
     * @see \Siren\Inbound\Service\Rest\RecordStorefrontOrderClaim
     */
    public function getStorefrontUrl(string $sourceSlug, string $storefrontKey, string $endpoint): string;
}
