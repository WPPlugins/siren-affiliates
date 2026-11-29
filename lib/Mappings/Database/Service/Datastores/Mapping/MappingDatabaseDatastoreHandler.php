<?php

namespace Siren\Mappings\Database\Service\Datastores\Mapping;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\CanInsertUnique;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Core\Models\Adapters\MappingAdapter;
use Siren\Mappings\Core\Models\Mapping;

class MappingDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MappingDatastoreHandler, CanInsertUnique
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MappingsTable $table,
        MappingAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Mapping::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        $this->assertFitsColumns($attributes);

        return parent::create($attributes);
    }

    /** @inheritDoc */
    public function insertUnique(array $attributes): DataModel
    {
        $this->assertFitsColumns($attributes);

        $attributes = $this->applyPhpDefaults($this->tenantScoping->decorateAttributes($attributes, $this->table));

        try {
            $this->serviceProvider->queryStrategy->insert($this->table, $attributes);
        } catch (DatastoreErrorException $e) {
            // The primary key and the unique key say the same thing here:
            // this mapping, or the one mapping this external record may
            // have, is already there.
            if (DuplicateKeyError::matches($e)) {
                throw new DuplicateEntryException('The external record is already mapped.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }

        // Not cached on purpose. See CanInsertUnique.
        $model = $this->modelAdapter->toModel($attributes);

        $this->serviceProvider->eventStrategy->broadcast(new RecordCreated($model));

        return $model;
    }

    /**
     * Refuses a value the column would cut short. MySQL in non-strict mode
     * truncates silently, and a truncated external id maps the wrong record.
     *
     * @param array<string, mixed> $attributes
     */
    protected function assertFitsColumns(array $attributes): void
    {
        foreach ($this->table->getColumns() as $column) {
            $name = $column->getName();
            if (!in_array($name, ['externalId', 'externalType'], true)) {
                continue;
            }

            $maxLength = $column->getTypeArgs()[0] ?? null;
            if ($maxLength !== null && isset($attributes[$name]) && strlen((string) $attributes[$name]) > $maxLength) {
                throw new InvalidArgumentException(\esc_html("Mapping $name exceeds its column length."));
            }
        }
    }
}
