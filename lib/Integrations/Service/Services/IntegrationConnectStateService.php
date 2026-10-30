<?php

namespace Siren\Integrations\Service\Services;

use Siren\Fulfillments\Core\Interfaces\FulfillmentMethodStorageService;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Integrations\Core\Models\IntegrationConnectState;

/**
 * Reports what the current org has wired up for each integration connector.
 *
 * The Integrations directory renders Beacon's connector catalog; this service
 * supplies the per-org truth Beacon can't know — which sources are connectable
 * on this install, which are connected, and which can pay out — by reading the
 * live registries directly:
 *
 * - available   ← the inbound-source registry ({@see InboundSourceProviderService})
 * - connected   ← a Property's live inbound connection + signing secret ({@see InboundConnectionService})
 * - testMode    ← no live connection, but a test connection + signing secret
 * - payoutReady ← the fulfillment-method registry ({@see FulfillmentMethodStorageService})
 *
 * It is deliberately the SaaS analogue of {@see \Siren\Recipes\Service\Services\StoreCapabilityService}
 * (which reports WordPress-plugin feature capabilities) — a different axis, so a
 * separate service rather than an overload of that one.
 */
class IntegrationConnectStateService
{
    protected InboundSourceProviderService $sources;
    protected InboundConnectionService $connections;
    protected FulfillmentMethodStorageService $methods;

    public function __construct(
        InboundSourceProviderService     $sources,
        InboundConnectionService         $connections,
        FulfillmentMethodStorageService  $methods
    ) {
        $this->sources = $sources;
        $this->connections = $connections;
        $this->methods = $methods;
    }

    /**
     * Connect-state for a set of connector slugs, keyed by slug.
     *
     * @param string[] $slugs The connector slugs to report on (the catalog's).
     * @return array<string, IntegrationConnectState>
     */
    public function forSlugs(array $slugs): array
    {
        $available = array_flip($this->sources->getSlugs());

        $states = [];
        foreach ($slugs as $slug) {
            $states[$slug] = $this->buildState($slug, isset($available[$slug]));
        }

        return $states;
    }

    /**
     * Annotate Beacon catalog cards with this org's connect-state and the
     * resolved setup mode, so the REST controller only wires request→response.
     *
     * Each card gains `connectState` (available/connected/payoutReady) and
     * `setupMode` (auto/coming_soon/link/managed/unknown). Cards without a slug,
     * or whose slug Siren doesn't recognize, are treated as fully disconnected.
     *
     * @param array<int, array<string, mixed>> $cards The Beacon connector cards.
     * @return array<int, array<string, mixed>>
     */
    public function annotate(array $cards): array
    {
        $slugs = [];
        foreach ($cards as $card) {
            $slug = (string) ($card['slug'] ?? '');
            if ($slug !== '') {
                $slugs[] = $slug;
            }
        }

        $states = $this->forSlugs($slugs);

        return array_map(
            function (array $card) use ($states): array {
                $slug = (string) ($card['slug'] ?? '');
                $state = $states[$slug] ?? new IntegrationConnectState($slug, false, false, false);

                $card['connectState'] = $state->toArray();
                $card['setupMode'] = $state->setupMode((string) ($card['setup'] ?? ''));

                return $card;
            },
            $cards
        );
    }

    /**
     * Connect-state for a single connector slug.
     *
     * @param string $slug The connector slug.
     * @return IntegrationConnectState
     */
    public function forSlug(string $slug): IntegrationConnectState
    {
        return $this->buildState($slug, in_array($slug, $this->sources->getSlugs(), true));
    }

    private function buildState(string $slug, bool $available): IntegrationConnectState
    {
        $connected = $this->isConnected($slug);

        return new IntegrationConnectState(
            $slug,
            $available,
            $connected,
            $this->isPayoutReady($slug),
            !$connected && $this->isConnectedInTestMode($slug)
        );
    }

    /**
     * Whether any of the org's Properties has completed the live signing-secret handshake for this source.
     *
     * Stays live-only: `connected` tells the merchant live deliveries will verify.
     */
    private function isConnected(string $slug): bool
    {
        return $this->connections->isConnectedAnywhere($slug);
    }

    /**
     * Whether any of the org's Properties has stored a signing secret for this source, live or test.
     */
    private function isConnectedInTestMode(string $slug): bool
    {
        return $this->connections->isActiveAnywhere($slug);
    }

    /**
     * Whether a fulfillment method for this slug is registered and can disburse.
     */
    private function isPayoutReady(string $slug): bool
    {
        $method = $this->methods->get($slug);

        return $method !== null && $method->isAvailable();
    }
}
