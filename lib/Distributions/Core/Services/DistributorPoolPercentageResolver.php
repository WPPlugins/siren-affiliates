<?php

namespace Siren\Distributions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;

/**
 * Resolves the revenue-percentage config value for a distributor.
 *
 * Reads the per-distributor key first, falling back to the legacy global
 * 'percentage' key so installs that haven't been re-saved through an
 * interceptor since the per-distributor migration keep resolving. Both
 * writers (REST interceptor, recipe import listener) and both readers
 * (allocation handler, distributor REST endpoint) share this helper so
 * the legacy fallback is retired in one place when the migration is done.
 */
class DistributorPoolPercentageResolver
{
    private const GROUP = 'distributor';
    private const CATEGORY = 'poolResolver';
    private const LEGACY_KEY = 'percentage';

    public function __construct(
        protected ConfigDatastore $configs,
    ) {
    }

    /**
     * Returns the raw config value (or null if neither key is set).
     *
     * @throws DatastoreErrorException
     */
    public function resolve(int $distributorId): ?int
    {
        $perDistributor = $this->configs->getConfigValue(
            self::GROUP,
            self::CATEGORY,
            (string) $distributorId,
        );
        if ($perDistributor !== null) {
            return (int) $perDistributor;
        }

        $legacy = $this->configs->getConfigValue(
            self::GROUP,
            self::CATEGORY,
            self::LEGACY_KEY,
        );
        return $legacy !== null ? (int) $legacy : null;
    }
}
