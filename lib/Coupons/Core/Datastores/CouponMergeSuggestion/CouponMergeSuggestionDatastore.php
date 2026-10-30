<?php

namespace Siren\Coupons\Core\Datastores\CouponMergeSuggestion;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastore as CouponMergeSuggestionDatastoreInterface;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastoreHandler;

class CouponMergeSuggestionDatastore implements CouponMergeSuggestionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        CouponMergeSuggestionDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
