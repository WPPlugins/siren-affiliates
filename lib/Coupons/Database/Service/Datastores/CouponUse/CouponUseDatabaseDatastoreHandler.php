<?php

namespace Siren\Coupons\Database\Service\Datastores\CouponUse;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastoreHandler;
use Siren\Coupons\Core\Models\Adapters\CouponUseAdapter;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Two requests can both record the same use of a store copy on one sale. The
 * database refuses the second through the use key, and the driver reports it
 * as a generic failure, which this turns into {@see DuplicateEntryException}.
 */
class CouponUseDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CouponUseDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CouponUsesTable $table,
        CouponUseAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CouponUse::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        try {
            return parent::create($attributes);
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e, CouponUsesTable::USE_KEY_INDEX)) {
                throw new DuplicateEntryException('This store coupon is already recorded as used on this sale.', 0, $e);
            }

            throw $e;
        }
    }
}
