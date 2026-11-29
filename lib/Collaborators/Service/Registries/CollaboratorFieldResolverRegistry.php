<?php

namespace Siren\Collaborators\Service\Registries;

use Siren\Vendor\PHPNomad\Framework\Interfaces\CanResolveFields;
use Siren\Vendor\PHPNomad\Framework\Traits\WithFieldResolver;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Core\Core\Traits\WithRefillableSet;

class CollaboratorFieldResolverRegistry implements CanDelete, CanSet, CanResolveFields
{
    use WithRefillableSet;
    use WithDelete;
    use WithFieldResolver;
}
