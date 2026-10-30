<?php

namespace Siren\Properties\Service\Datastores\ConnectedStoreProduct;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Properties\Core\Datastores\ConnectedStoreProduct\Interfaces\ConnectedStoreProductDatastoreHandler;
use Siren\Properties\Core\Models\Adapters\ConnectedStoreProductAdapter;
use Siren\Properties\Core\Models\ConnectedStoreProduct;

/**
 * Tenant-scoped: a property's products are always read and written within the
 * current org.
 *
 * Two requests can both find no row for one product and insert it. The
 * database refuses the second through the unique index, and the driver
 * reports that as a generic failure. It is turned into
 * {@see DuplicateEntryException} here, so the catalog updates the row the
 * other request wrote.
 */
class ConnectedStoreProductDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ConnectedStoreProductDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider        $serviceProvider,
        ConnectedStoreProductsTable    $table,
        ConnectedStoreProductAdapter   $adapter,
        TableSchemaService             $tableSchemaService,
        TenantScopingStrategy          $tenantScoping
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ConnectedStoreProduct::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tenantScoping = $tenantScoping;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        try {
            return parent::create($attributes);
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            if (DuplicateKeyError::matches($e)) {
                throw new DuplicateEntryException('This property already has the product.', 0, $e);
            }

            throw $e;
        }
    }
}
