<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Interfaces\InboundSourceStrategy;
use Siren\Inbound\Core\Interfaces\SupportsStorefrontVisits;
use Siren\Inbound\Service\Formatters\InboundConnectionFormatter;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;

/**
 * Adds the storefront snippet settings to a live connection's status payload.
 *
 * Only a source that records storefront visits gets them, and only on the
 * live connection: the storefront key is live-only, since a test-mode
 * delivery never becomes a sale. The key is minted here on first view, the
 * same way the webhook token is, so the snippet the merchant copies already
 * works.
 *
 * The settings also say how many days the script keeps a visit token, from
 * the org's programs ({@see StorefrontAttributionWindow}).
 *
 * @property InboundConnectionService $connections
 * @property InboundConnectionFormatter $formatter
 * @property StorefrontAttributionWindow|null $attributionWindow
 */
trait DescribesStorefront
{
    /**
     * @param array<string, mixed> $status The status payload.
     * @param string $slug The source slug.
     * @param InboundSourceStrategy $strategy The source.
     * @param string $mode The connection mode the payload describes.
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    protected function describeStorefront(array $status, string $slug, InboundSourceStrategy $strategy, string $mode): array
    {
        $storefront = $strategy instanceof SupportsStorefrontVisits ? $strategy->getStorefront() : null;

        if ($storefront === null || $mode !== InboundMode::LIVE) {
            return $status;
        }

        return $this->formatter->withStorefront(
            $status,
            $slug,
            $this->connections->getOrCreateStorefrontKey($slug),
            $storefront->getAttribute(),
            $this->connections->getReferralParam(),
            $storefront->takesClaims(),
            $this->attributionWindow?->days()
        );
    }
}
