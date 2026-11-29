<?php

namespace Siren\Products\Database\Service\Datastores\TransactionDetailProduct;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Products\Core\Datastores\TransactionDetailProduct\Interfaces\TransactionDetailProductDatastoreHandler;
use Siren\Products\Core\Models\Adapters\TransactionDetailProductAdapter;
use Siren\Products\Core\Models\TransactionDetailProduct;

/**
 * A sale line links a product once. When two writers link the same line and
 * product, the database refuses the second through the link key, which this
 * reports as {@see DuplicateEntryException}.
 */
class TransactionDetailProductDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements TransactionDetailProductDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TransactionDetailProductsTable $table,
        TransactionDetailProductAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = TransactionDetailProduct::class;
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
            if (DuplicateKeyError::matches($e, TransactionDetailProductsTable::LINK_KEY_INDEX)) {
                throw new DuplicateEntryException('This sale line is already linked to this product.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
