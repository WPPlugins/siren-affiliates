<?php

namespace Siren\Distributions\Service\Registries;

use Siren\Vendor\PHPNomad\Framework\Interfaces\CanResolveFields;
use Siren\Vendor\PHPNomad\Framework\Traits\WithFieldResolver;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

class DistributionFieldResolverRegistry implements CanDelete, CanSet, CanResolveFields
{
    use WithSet;
    use WithDelete;
    use WithFieldResolver;
}
