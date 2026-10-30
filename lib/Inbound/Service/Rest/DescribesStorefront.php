<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Interfaces\StorefrontTrackerLinks;
use Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits;
use Siren\Inbound\Service\Definitions\ShopifySourceDefinition;
use Siren\Inbound\Service\Definitions\StripeSourceDefinition;
use Siren\Inbound\Service\Formatters\InboundConnectionFormatter;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;

/**
 * Adds the storefront snippet settings to a live connection's status payload.
 *
 * Only a source that records storefront visits gets them, and only on the
 * live connection: the storefront key is live-only, since a test-mode
 * delivery never becomes a sale. The key is minted when setup starts, the
 * same way the webhook token is, so the snippet the merchant copies already
 * works. A read only shows a key that exists. A live connection without one,
 * such as one made before keys, says `storefrontPending` instead, and
 * starting setup again mints it.
 *
 * The settings also say how many days the script keeps a visit token, from
 * the org's programs ({@see StorefrontAttributionWindow}).
 *
 * Where the platform serves the hosted tracker and the session may see it
 * (an org admin on Siren Cloud with a tracker secret), they carry
 * `trackerToken` and `trackerScriptUrl` too. Otherwise both are left out and
 * the screens show the generated snippets. The token is the Property's: it
 * carries that Property's storefront keys and names it in a `prop` claim.
 *
 * @property InboundConnectionService $connections
 * @property InboundConnectionFormatter $formatter
 * @property StorefrontAttributionWindow|null $attributionWindow
 * @property StorefrontTrackerLinks|null $trackerLinks
 */
trait DescribesStorefront
{
    /**
     * @param array<string, mixed> $status The status payload.
     * @param string $slug The source slug.
     * @param InboundSourceStrategy $strategy The source.
     * @param string $mode The connection mode the payload describes.
     * @param bool $mint Whether to mint a missing key, which only starting setup does.
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     * @throws PropertyRequiredException When the choice of Property is the caller's.
     */
    protected function describeStorefront(array $status, string $slug, InboundSourceStrategy $strategy, string $mode, bool $mint = true): array
    {
        $storefront = $strategy instanceof SupportsStorefrontVisits ? $strategy->getStorefront() : null;

        if ($storefront === null || $mode !== InboundMode::LIVE) {
            return $status;
        }

        $key = $mint ? $this->connections->getOrCreateStorefrontKey($slug) : $this->connections->getStorefrontKey($slug);

        if ($key === null) {
            // Nothing to show until setup starts. A connection that started
            // before keys gets one when setup starts again.
            return ($status['started'] ?? false) === true ? $status + ['storefrontPending' => true] : $status;
        }

        $status = $this->formatter->withStorefront(
            $status,
            $slug,
            $key,
            $storefront->getAttribute(),
            $this->connections->getReferralParam(),
            $storefront->takesClaims(),
            $this->attributionWindow?->days()
        );

        if ($this->trackerLinks !== null && $this->trackerLinks->isAvailable()) {
            // The tracker line is the Property's: its keys only, for the sources
            // it has set up, and the Property named in the token.
            $propertyId = $this->connections->propertyOf($slug);
            $keys = [];

            foreach ($propertyId === null ? [] : $this->connections->storefrontKeysOf($propertyId) as $source => $sourceKey) {
                if (in_array($source, [ShopifySourceDefinition::SLUG, StripeSourceDefinition::SLUG], true)) {
                    $keys[$source] = $sourceKey;
                }
            }

            // This screen's own key is always among them.
            if (in_array($slug, [ShopifySourceDefinition::SLUG, StripeSourceDefinition::SLUG], true)) {
                $keys[$slug] ??= $key;
            }

            $referralParam = $this->connections->getReferralParam();
            $tracker = $this->trackerLinks->forStorefront(
                $key,
                $this->connections->getStorefrontIssuedAt($slug, $propertyId),
                $keys,
                $referralParam === InboundConnectionService::DEFAULT_REFERRAL_PARAM ? null : $referralParam,
                $propertyId
            );

            if ($tracker !== null) {
                $status['storefront'] = array_merge($status['storefront'], $tracker);
            }
        }

        return $status;
    }
}
