<?php

namespace Siren\FeatureFlagDefaults\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The feature flags the platform turns on for every org created from now on.
 *
 * A flag on here is written into each new org's own flags when the org is
 * created, before its founder's first session is decided, so work behind a
 * flag can run from signup onward on a platform that chooses it, such as
 * staging. Orgs that already exist are never changed. Every flag is off here
 * until someone turns it on, which is how production stays off.
 *
 * @see \Siren\Configs\Core\Interfaces\FeatureFlags
 * @see \Siren\FeatureFlagDefaults\Core\Services\NewOrgFeatureFlags
 */
interface NewOrgFeatureFlagDefaults
{
    /**
     * The known flags that are on for new orgs.
     *
     * @return list<string>
     * @throws DatastoreErrorException
     */
    public function onForNewOrgs(): array;

    /**
     * Turns the flag on or off for orgs created from now on.
     *
     * @throws \InvalidArgumentException When Siren does not know the flag.
     * @throws DatastoreErrorException
     */
    public function setForNewOrgs(string $flag, bool $on): void;
}
