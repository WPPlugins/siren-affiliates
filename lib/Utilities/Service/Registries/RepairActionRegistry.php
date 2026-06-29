<?php

namespace Siren\Utilities\Service\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * Id-keyed registry of {@see \Siren\Utilities\Core\Interfaces\RepairAction}
 * factories. Populated via the standard 3-tier Siren registry pattern
 * (registry + initiated event + registry service), matching
 * {@see \Siren\Incentives\Service\Registries\IncentiveResolverRegistry}.
 */
class RepairActionRegistry implements CanSet, CanGet, CanDelete
{
    use WithSet;
    use WithGet;
    use WithDelete;
}
