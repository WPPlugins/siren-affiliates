<?php

namespace Siren\Inbound\Service\Formatters;

use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Interfaces\InboundUrlProvider;
use Siren\Inbound\Core\Models\InboundConnection;

/**
 * Formats an inbound connection into the dashboard status payload.
 *
 * The raw signing secret is never exposed — only a masked preview. The
 * webhook URL (which embeds the endpoint token) is included so the dashboard
 * can show the exact URL to paste into the external platform.
 *
 * The payload names the connection's mode and whether the source can run a
 * test connection, so the dashboard only offers test mode where it works. It
 * says whether setup has started, so a setup screen offers to start it.
 *
 * A source whose storefront records referral visits also gets a `storefront`
 * block ({@see self::withStorefront()}): the public visit URL the theme
 * snippet calls, the order claim URL the checkout pixel calls, the cart
 * attribute the snippet writes, and the referral parameter it reads.
 * Other sources' payloads have no such key.
 *
 * @see \Siren\Inbound\Service\Rest\GetInboundConnection
 * @see \Siren\Inbound\Service\Rest\ConfigureInboundConnection
 */
class InboundConnectionFormatter
{
    protected InboundUrlProvider $urlProvider;

    public function __construct(InboundUrlProvider $urlProvider)
    {
        $this->urlProvider = $urlProvider;
    }

    /**
     * Formats the connection status payload for a source.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param InboundConnection|null $connection The org's connection, if any.
     * @param bool $supportsTestMode Whether the source can run a test connection.
     * @param string $mode The mode asked for, used when there is no connection.
     * @return array{sourceSlug: string, configured: bool, started: bool, webhookUrl: string|null, secretPreview: string|null, mode: string, supportsTestMode: bool}
     */
    public function toStatusArray(
        string             $sourceSlug,
        ?InboundConnection $connection,
        bool               $supportsTestMode = false,
        string             $mode = InboundMode::LIVE
    ): array {
        $configured = $connection !== null && $connection->getSigningSecret() !== '';

        return [
            'sourceSlug' => $sourceSlug,
            'configured' => $configured,
            // Whether the merchant started setting the source up, which is
            // when its webhook URL is made.
            'started' => $connection !== null,
            'webhookUrl' => $connection === null
                ? null
                : $this->urlProvider->getInboundUrl($sourceSlug, $connection->getToken()),
            'secretPreview' => $connection === null ? null : $connection->getSecretPreview(),
            'mode' => $connection === null ? $mode : $connection->getMode(),
            'supportsTestMode' => $supportsTestMode,
        ];
    }

    /**
     * Adds the storefront snippet settings to a status payload.
     *
     * @param array<string, mixed> $status The payload from {@see self::toStatusArray()}.
     * @param string $sourceSlug The inbound source slug.
     * @param string $storefrontKey The org's public storefront key.
     * @param string $attribute The cart attribute the snippet writes the tracking id to.
     * @param string $referralParam The query parameter the org's referral links carry.
     * @param bool $claimsTaken Whether the source takes order claims from a checkout pixel.
     * @param int|null $attributionWindowDays How many days the script keeps a visit token, when known.
     * @return array<string, mixed>
     */
    public function withStorefront(
        array  $status,
        string $sourceSlug,
        string $storefrontKey,
        string $attribute,
        string $referralParam,
        bool   $claimsTaken = false,
        ?int   $attributionWindowDays = null
    ): array {
        $status['storefront'] = [
            'visitUrl' => $this->urlProvider->getStorefrontUrl($sourceSlug, $storefrontKey, 'visits'),
            'claimUrl' => $claimsTaken ? $this->urlProvider->getStorefrontUrl($sourceSlug, $storefrontKey, 'orders') : null,
            'attribute' => $attribute,
            'referralParam' => $referralParam,
        ];

        if ($attributionWindowDays !== null) {
            $status['storefront']['attributionWindowDays'] = $attributionWindowDays;
        }

        return $status;
    }
}
