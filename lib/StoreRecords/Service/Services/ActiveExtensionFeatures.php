<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Extensions\Service\Builders\ExtensionQueryBuilder;
use Siren\Extensions\Service\Services\ExtensionRegistryService;
use Siren\StoreRecords\Core\Interfaces\PropertyFeatureSource;
use Siren\StoreRecords\Core\Interfaces\StoreIntegrationSource;
use Siren\StoreRecords\Core\Models\ReportedIntegration;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The features of a standalone install: the whole install is one store,
 * Property 0, and its active extensions provide what it supports.
 */
class ActiveExtensionFeatures implements PropertyFeatureSource, StoreIntegrationSource
{
    public function __construct(protected ExtensionRegistryService $extensions)
    {
    }

    /** @inheritDoc */
    public function featuresByProperty(): array
    {
        $features = [];

        foreach ($this->extensions->query((new ExtensionQueryBuilder())->isActive()) as $extension) {
            foreach ($extension->getSupports() as $feature) {
                $features[(string) $feature] = true;
            }
        }

        return [Fields::EVERY_PROPERTY => array_keys($features)];
    }

    /** @inheritDoc */
    public function integrationsByProperty(): array
    {
        $integrations = [];

        foreach ($this->extensions->query((new ExtensionQueryBuilder())->isActive()) as $extension) {
            $integrations[] = new ReportedIntegration($extension::getId(), $extension->getName(), array_values(array_map('strval', $extension->getSupports())));
        }

        return [Fields::EVERY_PROPERTY => ['name' => '', 'integrations' => $integrations]];
    }
}
