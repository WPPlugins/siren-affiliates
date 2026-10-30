<?php

namespace Siren\Inbound\Core\Interfaces;

/**
 * Hands the storefront setup screens the hosted tracker's one-line install.
 *
 * Only Siren Cloud serves the hosted tracker, so only the SaaS binds this.
 * Where nothing is bound the controllers leave the settings as they were and
 * the screens show the generated snippets.
 *
 * @see \Siren\SaaS\Tracker\SaaSStorefrontTrackerLinks
 */
interface StorefrontTrackerLinks
{
    /**
     * Whether the current session may see the tracker token, and whether this
     * environment can sign one. False means the settings carry no tracker.
     */
    public function isAvailable(): bool;

    /**
     * The token and the hosted script URL for one source's storefront key.
     *
     * @param string $storefrontKey The Property's public storefront key for the source.
     * @param int $issuedAt Unix time fixed per key, so the same org gets the same token every time.
     * @param array<string, string> $keys The Property's storefront key for each source that is set up, by source slug.
     * @param string|null $referralParam The org's referral parameter when it is not the default, else null.
     * @param int|null $propertyId The Property the keys belong to. A token without one is an older token, from before keys were kept by Property.
     * @return array{trackerToken: string, trackerScriptUrl: string}|null Null when the tracker is not available.
     */
    public function forStorefront(string $storefrontKey, int $issuedAt, array $keys = [], ?string $referralParam = null, ?int $propertyId = null): ?array;
}
