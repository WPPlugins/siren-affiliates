<?php

namespace Siren\FeatureFlagDefaults\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\FeatureFlagDefaults\Core\Interfaces\NewOrgFeatureFlagDefaults;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\FeatureFlagDefaultDatastore;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastore as FeatureFlagDefaultDatastoreInterface;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastoreHandler;
use Siren\FeatureFlagDefaults\Service\Datastores\FeatureFlagDefault\FeatureFlagDefaultDatabaseDatastoreHandler;
use Siren\FeatureFlagDefaults\Service\Listeners\ApplyNewOrgFeatureFlags;
use Siren\FeatureFlagDefaults\Service\Services\DatastoreNewOrgFeatureFlagDefaults;
use Siren\Organizations\Core\Events\OrgCreated;

/**
 * The feature flags the platform turns on for every new org. Loaded where
 * orgs are created, Siren Cloud and the integration harness.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            FeatureFlagDefaultDatabaseDatastoreHandler::class => FeatureFlagDefaultDatastoreHandler::class,
            FeatureFlagDefaultDatastore::class => FeatureFlagDefaultDatastoreInterface::class,
            DatastoreNewOrgFeatureFlagDefaults::class => NewOrgFeatureFlagDefaults::class,
        ];
    }

    /**
     * @return array<class-string, class-string>
     */
    public function getListeners(): array
    {
        return [
            OrgCreated::class => ApplyNewOrgFeatureFlags::class,
        ];
    }
}
