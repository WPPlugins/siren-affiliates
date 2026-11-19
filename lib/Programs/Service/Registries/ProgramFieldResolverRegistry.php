<?php

namespace Siren\Programs\Service\Registries;

use Siren\Vendor\PHPNomad\Framework\Interfaces\CanResolveFields;
use Siren\Vendor\PHPNomad\Framework\Traits\WithFieldResolver;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * The program field resolvers, filled again by every request that broadcasts
 * ProgramResolverRegistryInitiated.
 *
 * The registry's get() runs a stored callable once and keeps what it returned.
 * Registering an id again stores a new callable, so it also forgets that the
 * id was run. Without that, a process that outlives one request, such as a
 * long-lived worker or a test, reads the new callable back as the value and
 * answers a Closure in place of the field.
 */
class ProgramFieldResolverRegistry implements CanDelete, CanSet, CanResolveFields
{
    use WithSet {
        set as private storeResolver;
    }
    use WithDelete;
    use WithFieldResolver;

    /**
     * @param string $id
     * @param callable(): object $value
     * @return void
     */
    public function set(string $id, callable $value)
    {
        $this->storeResolver($id, $value);
        unset($this->initialized[$id]);
    }
}
