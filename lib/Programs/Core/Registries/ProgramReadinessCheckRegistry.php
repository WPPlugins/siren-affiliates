<?php

namespace Siren\Programs\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * The readiness checks packages add, keyed by the check's class-string. Each
 * value is a lazy factory that builds a
 * {@see \Siren\Programs\Core\Interfaces\ProgramReadinessCheck}. Filled
 * through ProgramReadinessCheckRegistryInitiated.
 */
class ProgramReadinessCheckRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithSet;
    use WithGet;
}
