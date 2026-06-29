<?php

namespace Siren\Collaborators\Service\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

class CollaboratorLocatorRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithGet;
    use WithSet;

    /**
     * Returns the list of keys in this registry.
     *
     * @return array
     */
    public function getKeys(): array
    {
        return array_keys($this->registry);
    }
}