<?php

namespace Siren\Integrations\Core\Models;

/**
 * What the current org has actually wired up for one integration connector.
 *
 * This is Siren's side of an integration card: the Beacon catalog says what a
 * connector *is* (capabilities, editions, tier, setup hint); this says what the
 * org has *done* with it on this install. The Integrations directory merges the
 * two so a card can render "Connected", "Use this integration", "coming soon", or
 * a link to the product.
 *
 * - available:   a self-serve inbound source is registered for the slug, so Siren
 *                Cloud can receive its webhooks (the auto-connect path exists).
 * - connected:   the org has stored a signing secret for that source — the
 *                handshake is complete and deliveries will verify.
 * - payoutReady: a fulfillment method is registered for the slug and reports it
 *                can currently disburse (keys configured / account onboarded).
 * - testMode:    the org has no live connection but has stored a test-mode
 *                signing secret, so the store is connected for trying Siren
 *                out. Its test deliveries verify and its live ones don't.
 *
 * @see \Siren\Integrations\Service\Services\IntegrationConnectStateService
 */
final class IntegrationConnectState
{
    public function __construct(
        protected readonly string $slug,
        protected readonly bool $available,
        protected readonly bool $connected,
        protected readonly bool $payoutReady,
        protected readonly bool $testMode = false
    ) {
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function isConnected(): bool
    {
        return $this->connected;
    }

    public function isPayoutReady(): bool
    {
        return $this->payoutReady;
    }

    public function isTestMode(): bool
    {
        return $this->testMode;
    }

    /**
     * The connect-state as a plain array for the catalog response.
     *
     * @return array{available: bool, connected: bool, payoutReady: bool, testMode: bool}
     */
    public function toArray(): array
    {
        return [
            'available' => $this->available,
            'connected' => $this->connected,
            'payoutReady' => $this->payoutReady,
            'testMode' => $this->testMode,
        ];
    }

    /**
     * Resolve the primary action for a card by combining Beacon's setup hint
     * with whether Siren can actually connect this source on this install.
     *
     * Returns exactly one of:
     *  - `auto`        webhook connector with a Siren source registered → connect in-app
     *  - `coming_soon` webhook connector Siren Cloud doesn't yet have a source for
     *  - `link`        a WordPress plugin — link the merchant to the product
     *  - `managed`     consultative — talk to sales
     *  - `unknown`     any unrecognized Beacon setup hint (never leaks the raw value)
     *
     * @param string $beaconSetup Beacon's raw setup hint ('webhook' | 'plugin' | 'managed').
     * @return string
     */
    public function setupMode(string $beaconSetup): string
    {
        switch ($beaconSetup) {
            case 'webhook':
                return $this->available ? 'auto' : 'coming_soon';
            case 'plugin':
                return 'link';
            case 'managed':
                return 'managed';
            default:
                return 'unknown';
        }
    }
}
