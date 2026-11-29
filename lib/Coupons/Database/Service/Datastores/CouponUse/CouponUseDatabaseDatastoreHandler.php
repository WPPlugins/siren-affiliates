<?php

namespace Siren\Coupons\Database\Service\Datastores\CouponUse;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Interfaces\SetIfNullStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Coupons\Core\Interfaces\OpenCouponUseClaim;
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
class CouponUseDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CouponUseDatastoreHandler, OpenCouponUseClaim
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CouponUsesTable $table,
        CouponUseAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected SetIfNullStrategy $setIfNull
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CouponUse::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Links an open use to a sale with one UPDATE that fills only an empty
     * transaction, picked by its id inside the current tenant. The handler
     * caches rows and this goes around its own update, so the cached row is
     * dropped in both shapes the handler caches it.
     *
     * @inheritDoc
     */
    public function claim(int $useId, int $transactionId): bool
    {
        $scoped = $this->tenantScoping->decorateCompoundKey(['id' => $useId], $this->table);

        try {
            $claimed = $this->setIfNull->setIfNull($this->table->getName(), $scoped, 'transactionId', $transactionId);
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e, CouponUsesTable::USE_KEY_INDEX)) {
                // The sale already has a use of this store copy.
                return false;
            }

            throw $e;
        }

        $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem(['id' => $useId]));
        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem(['id' => $useId]));

        return $claimed;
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
                throw new DuplicateEntryException('This store coupon is already recorded as used on this sale.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
