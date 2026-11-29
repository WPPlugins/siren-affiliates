<?php

namespace Siren\Products\Database\Service\Datastores\ProductMergeSuggestion;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastoreHandler;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\StoreRecords\Core\Models\Adapters\MergeSuggestionAdapter;
use Siren\StoreRecords\Core\Models\MergeSuggestion;

/**
 * A pair of products is suggested once. When two requests suggest it at once,
 * the database refuses the second through the pair key, which this reports
 * as {@see DuplicateEntryException}.
 */
class ProductMergeSuggestionDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProductMergeSuggestionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProductMergeSuggestionsTable $table,
        MergeSuggestionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = MergeSuggestion::class;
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
            if (DuplicateKeyError::matches($e, MergeSuggestion::PAIR_KEY_INDEX)) {
                throw new DuplicateEntryException('These two products are already suggested as a match.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
    }
}
