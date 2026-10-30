<?php

namespace Siren\Coupons\Database\Service\Datastores\Coupon;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastoreHandler;
use Siren\Coupons\Core\Models\Adapters\CouponAdapter;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CouponDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CouponDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CouponsTable $table,
        CouponAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Coupon::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
