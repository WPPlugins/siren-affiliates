<?php

namespace Siren\Reporting\Database\Service\Datastores\ConnectionHealth;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Core\Interfaces\SetIfNullStrategy;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces\ConnectionHealthDatastoreHandler;
use Siren\Reporting\Core\Models\Adapters\ConnectionHealthAdapter;
use Siren\Reporting\Core\Models\ConnectionHealth;

/**
 * Database handler for the connection health records.
 *
 * @see ConnectionHealthTable
 */
class ConnectionHealthDatabaseHandler extends TenantScopedDatabaseDatastoreHandler implements ConnectionHealthDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ConnectionHealthTable $table,
        ConnectionHealthAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected SetIfNullStrategy $setIfNull
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ConnectionHealth::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Fills Broken Since with one UPDATE that matches only an empty column on
     * a record that is still broken, picked by the record's id inside the
     * current tenant. A scan that found the connection ok since the break was
     * saved has cleared the column and left the record ok, and must not get a
     * break written back onto it. The update goes around the
     * handler's own update, so the cached row is dropped in both shapes the
     * handler caches it.
     *
     * @inheritDoc
     */
    public function claimBreak(int $id, int $since): bool
    {
        $scoped = $this->tenantScoping->decorateCompoundKey(['id' => $id, 'status' => ConnectionHealth::STATUS_BROKEN], $this->table);
        $claimed = $this->setIfNull->setIfNull($this->table->getName(), $scoped, 'brokenSince', $since);

        $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem(['id' => $id]));
        $this->serviceProvider->cacheableService->delete($this->getBareCacheContextForItem(['id' => $id]));

        return $claimed;
    }
}
