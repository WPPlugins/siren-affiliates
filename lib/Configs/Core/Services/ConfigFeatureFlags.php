<?php

namespace Siren\Configs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;

/**
 * Feature flags kept in the org's own config, one row per flag that is on.
 *
 * The config table belongs to the org, so each org answers for itself and a
 * worker that runs tasks for many orgs reads the flags of the org it is
 * working for.
 */
class ConfigFeatureFlags implements FeatureFlags
{
    public const CONFIG_TYPE = 'featureFlags';
    public const CONFIG_SUBTYPE = 'org';
    public const ON = '1';

    public function __construct(protected ConfigDatastore $configs)
    {
    }

    public function isOn(string $flag): bool
    {
        if (!FeatureFlag::isKnown($flag)) {
            return false;
        }

        try {
            $value = $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $flag, null);
        } catch (DatastoreErrorException $e) {
            return false;
        }

        return $value === self::ON || $value === 1 || $value === true;
    }

    public function activeFlags(): array
    {
        return array_values(array_filter(FeatureFlag::all(), fn(string $flag) => $this->isOn($flag)));
    }

    public function set(string $flag, bool $on): void
    {
        if (!FeatureFlag::isKnown($flag)) {
            throw new \InvalidArgumentException(\esc_html("Siren has no feature flag named '{$flag}'."));
        }

        if ($on) {
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $flag, self::ON);

            return;
        }

        $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $flag);
    }
}
