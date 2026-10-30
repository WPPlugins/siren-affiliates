<?php

namespace Siren\Obligations\Database\Service\Datastores\Obligation;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Obligations\Core\Models\Adapters\ObligationAdapter;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Obligations, stored.
 *
 * On Siren Cloud each obligation carries the Property of the store whose
 * sale it pays for, stamped from its conversions
 * ({@see \Siren\Conversions\Database\Service\Datastores\Conversion\ConversionDatabaseDatastoreHandler}).
 * The model does not read that stamp, so {@see sharedBy()} reads it here,
 * for the reward events to name. Elsewhere the table has no Property
 * column, and every obligation belongs to none.
 */
class ObligationDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ObligationDatastoreHandler, ObligationProperties
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ObligationsTable $table,
        ObligationAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Obligation::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function sharedBy(array $obligationIds): ?int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $obligationIds), static fn(int $id): bool => $id > 0)));

        if ($ids === [] || !$this->tableHasColumn($this->table, 'propertyId')) {
            return null;
        }

        $rows = $this->bookkeepingRows($this->table, ['propertyId'], 'id', $ids);
        $properties = array_unique(array_map(static fn(array $row): int => (int) ($row['propertyId'] ?? 0), $rows));

        if (count($rows) !== count($ids) || count($properties) !== 1) {
            return null;
        }

        $propertyId = reset($properties);

        return $propertyId > 0 ? $propertyId : null;
    }
}
