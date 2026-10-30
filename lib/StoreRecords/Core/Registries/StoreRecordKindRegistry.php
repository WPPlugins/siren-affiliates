<?php

namespace Siren\StoreRecords\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;

/**
 * The kinds of store records this build keeps, keyed by kind, such as
 * `coupon`. Filled on {@see \Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated}.
 */
class StoreRecordKindRegistry implements CanDelete, CanSet, CanGet
{
    use WithDelete;
    use WithSet;
    use WithGet;
}
