<?php

namespace Siren\Configs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Reads and sets the current org's feature flags.
 *
 * The flags are named in {@see \Siren\Configs\Core\Enums\FeatureFlag}. Each
 * is off unless the org's config says otherwise, and a name Siren does not
 * know is never on.
 */
interface FeatureFlags
{
    /**
     * Whether the flag is on for the current org. A flag that cannot be read
     * counts as off.
     */
    public function isOn(string $flag): bool;

    /**
     * Every known flag that is on for the current org.
     *
     * @return list<string>
     */
    public function activeFlags(): array;

    /**
     * Turns the flag on or off for the current org.
     *
     * @throws \InvalidArgumentException When Siren does not know the flag.
     * @throws DatastoreErrorException
     */
    public function set(string $flag, bool $on): void;
}
