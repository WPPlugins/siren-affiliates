<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerIdentity;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastoreHandler;
use Siren\Customers\Core\Models\Adapters\CustomerIdentityAdapter;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\LiveIdentityMatch;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Siren\StoreRecords\Service\Services\LiveIdentityMatchGuard;

/**
 * Stores customer identities, and holds every writer to the two rules that
 * make one store customer one row.
 *
 * - **The platform key.** One row for each `(propertyId, integration,
 *   platformId)` once the store's id is known. The unique index enforces it,
 *   and a lost race reports as {@see DuplicateEntryException}.
 * - **The guest key.** A guest has no store id, so the email is the only key
 *   the store has. Among live guest identities at one store, an email hash
 *   belongs to one identity. An account's hash claims nothing, because a
 *   guest and an account with one email are two identities. No index can say
 *   this, so creates, and updates that change the hash, the store, the
 *   store id or the deleted flag, run through {@see LiveIdentityMatchGuard},
 *   which checks and writes under a lock on the hash. A conflict reports as
 *   {@see LiveMatchTakenException}.
 *
 * An unknown store id is stored as NULL, never the empty string, so it never
 * takes the platform key.
 */
class CustomerIdentityDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CustomerIdentityDatastoreHandler
{
    /** The lock namespace for customers' email hashes. */
    public const KIND = 'customer';

    /** The fields whose change can make a new claim on a code at a store. */
    protected const CLAIM_FIELDS = [...CustomerIdentity::MATCH_COLUMNS, Fields::PROPERTY_ID, Fields::INTEGRATION, Fields::PLATFORM_ID, Fields::DELETED];

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CustomerIdentitiesTable $table,
        CustomerIdentityAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected LiveIdentityMatchGuard $liveMatches
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CustomerIdentity::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * @throws LiveMatchTakenException When another live guest identity at the store holds the email hash.
     * @throws DuplicateEntryException When the store's customer already has an identity.
     * @throws DatastoreErrorException
     */
    public function create(array $attributes): DataModel
    {
        $attributes = self::withPlatformIdOrNull($attributes);

        return $this->liveMatches->write($this, $this->claimOf($attributes, null), fn () => $this->insert($attributes));
    }

    /**
     * @param non-empty-array<string, int> $ids
     * @param array<string, mixed> $attributes
     * @throws LiveMatchTakenException When the change makes the identity claim a hash another live guest identity at the store holds.
     * @throws DuplicateEntryException When the change gives it a store id another identity has.
     * @throws DatastoreErrorException
     */
    public function updateCompound($ids, array $attributes): void
    {
        $attributes = self::withPlatformIdOrNull($attributes);

        if (array_intersect(array_keys($attributes), self::CLAIM_FIELDS) === []) {
            $this->change($ids, $attributes);

            return;
        }

        /** @var CustomerIdentity $current */
        $current = $this->findFromCompound($ids);
        $after = [...$this->modelAdapter->toArray($current), ...$attributes];

        $this->liveMatches->write($this, $this->claimOf($after, $current->getId()), function () use ($ids, $attributes) {
            $this->change($ids, $attributes);
        });
    }

    /**
     * What a row with these values claims at its store.
     *
     * @param array<string, mixed> $row
     */
    protected function claimOf(array $row, ?int $identityId): LiveIdentityMatch
    {
        $guest = Fields::platformIdOrNull($row[Fields::PLATFORM_ID] ?? null) === null;

        return new LiveIdentityMatch(
            self::KIND,
            (int) ($row[Fields::PROPERTY_ID] ?? Fields::EVERY_PROPERTY),
            (string) ($row[Fields::INTEGRATION] ?? Fields::EVERY_INTEGRATION),
            CustomerIdentity::MATCH_COLUMNS,
            // An account claims nothing at its store.
            $guest ? [(string) ($row['emailHash'] ?? '')] : [],
            !(bool) (int) ($row[Fields::DELETED] ?? 0),
            $identityId,
            // The guest key holds among guest identities only.
            [['column' => Fields::PLATFORM_ID, 'operator' => 'IS NULL', 'value' => []]]
        );
    }

    /**
     * @param array<string, mixed> $attributes
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    protected function insert(array $attributes): DataModel
    {
        try {
            return parent::create($attributes);
        } catch (DuplicateEntryException $e) {
            throw $e;
        } catch (DatastoreErrorException $e) {
            throw self::platformKeyTaken($e) ?? $e;
        }
    }

    /**
     * @param non-empty-array<string, int> $ids
     * @param array<string, mixed> $attributes
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    protected function change(array $ids, array $attributes): void
    {
        try {
            parent::updateCompound($ids, $attributes);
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

        return new DuplicateEntryException('This store customer already has an identity in Siren.', 0, $error);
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
