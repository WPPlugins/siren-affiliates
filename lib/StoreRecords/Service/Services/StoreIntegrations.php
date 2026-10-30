<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource;

/**
 * Whether a store runs an integration, for a route that ties a record to one,
 * such as adding a product or linking a coupon a store names.
 *
 * A store runs the integrations {@see StoreIntegrationSource} lists for its
 * Property: on WordPress the active extensions of Property 0, in Siren Cloud
 * the Property's live and test inbound connections and its connected site's report.
 * With the integration preview on, the list holds the Property's preview
 * integrations too, so they count as present.
 */
class StoreIntegrations
{
    public function __construct(protected StoreIntegrationSource $integrations)
    {
    }

    /**
     * @param string $integration The integration's id, such as `wc` or `stripe`.
     * @throws DatastoreErrorException
     */
    public function runs(int $propertyId, string $integration): bool
    {
        $store = $this->integrations->integrationsByProperty()[$propertyId] ?? null;

        if ($store === null) {
            return false;
        }

        foreach ($store['integrations'] as $running) {
            if ($running->id === $integration) {
                return true;
            }
        }

        return false;
    }
}
