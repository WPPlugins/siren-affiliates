<?php

namespace Siren\Jobs\Service\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * Type-keyed registry of {@see \Siren\Jobs\Core\Interfaces\JobExecutor}
 * factories. Populated by listeners of
 * {@see \Siren\Jobs\Core\Events\JobExecutorRegistryInitiated} through
 * the standard 3-tier pattern used by every other Siren registry
 * (IncentiveResolverRegistry, IncentiveRegistry, ComponentRegistry,
 * etc.).
 */
class JobExecutorRegistry implements CanSet, CanGet, CanDelete
{
    use WithSet;
    use WithGet;
    use WithDelete;
}
