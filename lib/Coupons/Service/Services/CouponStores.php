<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Extensions\Core\Enums\Features;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * The stores a member can reach, each with the integrations on it that
 * provide coupons. The Coupon codes screen names stores from it, and "Add a
 * code the store hasn't sent" offers only these integrations, so a code is
 * only ever added for an integration the store runs.
 *
 * An integration shown for the integration preview says `preview: true`. A code
 * added for one is kept in Siren, like any code a store hasn't sent, and
 * nothing is sent to a store.
 */
class CouponStores
{
    public function __construct(
        protected StoreIntegrationSource $integrations,
        protected ReachableProperties $reachable
    ) {
    }

    /**
     * @return list<array{id: int, name: string, integrations: list<array{slug: string, label: string, preview?: true}>}>
     * @throws DatastoreErrorException
     */
    public function list(): array
    {
        $reachable = $this->reachable->getReachablePropertyIds();
        $stores = [];

        foreach ($this->integrations->integrationsByProperty() as $propertyId => $store) {
            if ($reachable !== null && !in_array((int) $propertyId, $reachable, true)) {
                continue;
            }

            $choices = [];
            foreach ($store['integrations'] as $integration) {
                if (in_array(Features::Coupons, $integration->supports, true)) {
                    $choices[$integration->id] = ['slug' => $integration->id, 'label' => $integration->name] + ($integration->preview ? ['preview' => true] : []);
                }
            }

            $stores[] = ['id' => (int) $propertyId, 'name' => $store['name'], 'integrations' => array_values($choices)];
        }

        return $stores;
    }

    /**
     * Whether the store runs an integration that provides coupons by that id.
     *
     * @throws DatastoreErrorException
     */
    public function offers(int $propertyId, string $integration): bool
    {
        foreach ($this->list() as $store) {
            if ($store['id'] === $propertyId) {
                return in_array($integration, array_column($store['integrations'], 'slug'), true);
            }
        }

        return false;
    }
}
