<?php

namespace Siren\Coupons\Core\Datastores\CouponUse;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore as CouponUseDatastoreInterface;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastoreHandler;

class CouponUseDatastore implements CouponUseDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        CouponUseDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
