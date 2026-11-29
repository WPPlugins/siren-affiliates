<?php

namespace Siren\Products\Database\Service\Datastores\ProductOwner;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Products\Core\Datastores\ProductOwner\Interfaces\ProductOwnerDatastoreHandler;
use Siren\Products\Core\Models\Adapters\ProductOwnerAdapter;
use Siren\Products\Core\Models\ProductOwner;

/**
 * Two requests can both link the same collaborator to a product. The
 * database refuses the second through the owner key, and the driver reports
 * it as a generic failure, which this turns into
 * {@see DuplicateEntryException}.
 *
 * The cap of {@see ProductOwner::MAX_PER_PRODUCT} owners is held by the owner
 * service, which replaces a product's owners as one set.
 */
class ProductOwnerDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProductOwnerDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProductOwnersTable $table,
        ProductOwnerAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ProductOwner::class;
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
            if (DuplicateKeyError::matches($e, ProductOwnersTable::OWNER_KEY_INDEX)) {
                throw new DuplicateEntryException('This collaborator already owns this product.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
