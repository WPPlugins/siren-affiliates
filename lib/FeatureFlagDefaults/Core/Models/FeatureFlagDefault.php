<?php

namespace Siren\FeatureFlagDefaults\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One feature flag the platform turns on for every new org. A flag with no
 * row is off for new orgs.
 */
final class FeatureFlagDefault implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(int $id, protected string $flag)
    {
        $this->id = $id;
    }

    /** The flag's name, from {@see \Siren\Configs\Core\Enums\FeatureFlag}. */
    public function getFlag(): string
    {
        return $this->flag;
    }
}
