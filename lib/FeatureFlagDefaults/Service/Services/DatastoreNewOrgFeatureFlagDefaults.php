<?php

namespace Siren\FeatureFlagDefaults\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\FeatureFlagDefaults\Core\Interfaces\NewOrgFeatureFlagDefaults;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastore;

/**
 * The platform's feature flags for new orgs, kept one row per flag that is
 * on. A name Siren does not know is never on, even if a row names it.
 */
class DatastoreNewOrgFeatureFlagDefaults implements NewOrgFeatureFlagDefaults
{
    public function __construct(protected FeatureFlagDefaultDatastore $defaults)
    {
    }

    /** @inheritDoc */
    public function onForNewOrgs(): array
    {
        $on = [];

        foreach ($this->defaults->all() as $row) {
            if (FeatureFlag::isKnown($row->getFlag())) {
                $on[] = $row->getFlag();
            }
        }

        return array_values(array_unique($on));
    }

    /** @inheritDoc */
    public function setForNewOrgs(string $flag, bool $on): void
    {
        if (!FeatureFlag::isKnown($flag)) {
            throw new \InvalidArgumentException(\esc_html("Siren has no feature flag named '{$flag}'."));
        }

        $existing = $this->defaults->findByFlag($flag);

        if ($on && $existing === null) {
            try {
                $this->defaults->create(['flag' => $flag]);
            } catch (DuplicateEntryException $e) {
                // Turned on by a concurrent request.
            }

            return;
        }

        if (!$on && $existing !== null) {
            try {
                $this->defaults->delete($existing->getId());
            } catch (RecordNotFoundException $e) {
                // Turned off by a concurrent request.
            }
        }
    }
}
