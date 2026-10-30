<?php

namespace Siren\Products\Database\Service\Datastores\ProductIdentity;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Products\Core\Datastores\ProductIdentity\Interfaces\ProductIdentityDatastoreHandler;
use Siren\Products\Core\Models\Adapters\ProductIdentityAdapter;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Stores product identities, one row for each store listing.
 *
 * The platform key, unique on `(propertyId, integration, platformId)` once
 * the store's id is known, keeps a listing to one row. When two requests
 * create the same listing at once, the database refuses the second, and this
 * reports it as {@see DuplicateEntryException} so the caller can use the
 * winner's row.
 *
 * Unlike a coupon's code, a product's name and SKU may repeat among live
 * listings at one store, so there is no live-match lock here.
 *
 * An unknown store id is stored as NULL, never the empty string, so it never
 * takes the platform key.
 */
class ProductIdentityDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProductIdentityDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        ProductIdentitiesTable $table,
        ProductIdentityAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = ProductIdentity::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * @throws DuplicateEntryException When the store's listing already has an identity.
     * @throws DatastoreErrorException
     */
    public function create(array $attributes): DataModel
    {
        try {
            return parent::create(self::withPlatformIdOrNull($attributes));
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw self::platformKeyTaken($e) ?? $e;
        }
    }

    /**
     * @param non-empty-array<string, int> $ids
     * @param array<string, mixed> $attributes
     * @throws DuplicateEntryException When the change gives it a store id another identity has.
     * @throws DatastoreErrorException
     */
    public function updateCompound($ids, array $attributes): void
    {
        try {
            parent::updateCompound($ids, self::withPlatformIdOrNull($attributes));
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw self::platformKeyTaken($e) ?? $e;
        }
    }

    protected static function platformKeyTaken(DatastoreErrorException $error): ?DuplicateEntryException
    {
        if (!DuplicateKeyError::matches($error, Fields::PLATFORM_KEY_INDEX)) {
            return null;
        }

        return new DuplicateEntryException('This store product already has an identity in Siren.', 0, $error);
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected static function withPlatformIdOrNull(array $attributes): array
    {
        if (array_key_exists(Fields::PLATFORM_ID, $attributes)) {
            $attributes[Fields::PLATFORM_ID] = Fields::platformIdOrNull($attributes[Fields::PLATFORM_ID]);
        }

        return $attributes;
    }
}
