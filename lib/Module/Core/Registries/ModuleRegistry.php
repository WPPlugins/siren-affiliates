<?php

namespace Siren\Module\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

class ModuleRegistry implements CanSet, CanGet, CanDelete
{
    use WithSet;
    use WithDelete;
    use WithGet;
}
