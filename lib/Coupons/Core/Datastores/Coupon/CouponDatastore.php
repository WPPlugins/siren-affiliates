<?php

namespace Siren\Coupons\Core\Datastores\Coupon;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore as CouponDatastoreInterface;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastoreHandler;

class CouponDatastore implements CouponDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        CouponDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
