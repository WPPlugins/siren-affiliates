<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Extensions\Core\Enums\Features;
use Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource;
use Siren\StoreRecords\Core\Models\ReportedIntegration;
use Throwable;

/**
 * The stores that can take store credit at their checkout.
 *
 * A store can when one of the integrations {@see StoreIntegrationSource}
 * lists for it supports {@see Features::CreditRedemption}. On WordPress that
 * is Property 0 with WooCommerce, Easy Digital Downloads or LifterLMS store
 * credit active. In Siren Cloud it is each connected site that reported such
 * an integration, and each store whose own source declares the feature.
 *
 * An integration shown only for the integration preview never counts, since
 * nothing reaches a store that isn't connected.
 */
class CreditRedeemingStores
{
    public function __construct(protected StoreIntegrationSource $integrations)
    {
    }

    /**
     * Each store that can take store credit, its name keyed by Property id.
     * Empty when none can, or when the stores can't be read, such as outside
     * any org.
     *
     * Read fresh on every call. The container keeps one instance for a whole
     * worker, which takes in more than one org's work.
     *
     * @return array<int, string>
     */
    public function all(): array
    {
        try {
            $byProperty = $this->integrations->integrationsByProperty();
        } catch (Throwable) {
            return [];
        }

        $stores = [];

        foreach ($byProperty as $propertyId => $store) {
            foreach ($store['integrations'] as $integration) {
                if (self::redeems($integration)) {
                    $stores[(int) $propertyId] = $store['name'];
                    break;
                }
            }
        }

        return $stores;
    }

    public function any(): bool
    {
        return $this->all() !== [];
    }

    public function redeemsAt(int $propertyId): bool
    {
        return isset($this->all()[$propertyId]);
    }

    /**
     * Whether an integration a store reported can take store credit.
     */
    public static function redeems(ReportedIntegration $integration): bool
    {
        return !$integration->preview && in_array(Features::CreditRedemption, $integration->supports, true);
    }
}
