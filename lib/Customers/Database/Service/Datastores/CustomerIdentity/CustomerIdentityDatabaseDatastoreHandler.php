<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerIdentity;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
     * @inheritDoc
     */
    public function accountFactCountsByStore(array $propertyIds): array
    {
        $propertyIds = array_values(array_unique(array_filter(array_map('intval', $propertyIds), static fn (int $id): bool => $id > 0)));

        if ($propertyIds === []) {
            return [];
        }

        $counts = [];
        $live = [
            ['column' => Fields::PROPERTY_ID, 'operator' => 'IN', 'value' => $propertyIds],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ];

        // One read for every store: how many identities hold an account, say
        // they hold none, or say nothing, by the fact's own column.
        foreach ($this->groupedCounts($live, [Fields::PROPERTY_ID, CustomerIdentity::HOLDS_ACCOUNT_COLUMN]) as $row) {
            $store = (int) $row[Fields::PROPERTY_ID];
            $counts[$store] ??= ['holds' => 0, 'guests' => 0, 'unknown' => 0, 'unknownNamed' => 0];
            $held = $row[CustomerIdentity::HOLDS_ACCOUNT_COLUMN];
            $key = $held === null ? 'unknown' : ((int) $held === 1 ? 'holds' : 'guests');
            $counts[$store][$key] += (int) $row['count'];
        }

        // One more for the ones that say nothing: which of them name the buyer.
        foreach ($this->groupedCounts([
            ...$live,
            ['column' => CustomerIdentity::HOLDS_ACCOUNT_COLUMN, 'operator' => 'IS NULL', 'value' => null],
            ['column' => Fields::PLATFORM_ID, 'operator' => 'IS NOT NULL', 'value' => null],
        ], [Fields::PROPERTY_ID]) as $row) {
            // A store the first read didn't find has no identity to count.
            if (isset($counts[(int) $row[Fields::PROPERTY_ID]])) {
                $counts[(int) $row[Fields::PROPERTY_ID]]['unknownNamed'] = (int) $row['count'];
            }
        }

        return $counts;
    }

    /**
     * Counts the org's rows that meet the conditions, grouped by the columns.
     *
     * @param list<array{column: string, operator: string, value: mixed}> $clauses
     * @param non-empty-list<string> $groupBy
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function groupedCounts(array $clauses, array $groupBy): array
    {
        $this->initiateQuery(null, null, null, 'ASC', $groupBy)->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => $clauses]]));
        $this->serviceProvider->queryBuilder->count('*', 'count')->groupBy(...$groupBy);

        try {
            return array_values($this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder));
        } catch (RecordNotFoundException) {
            return [];
        }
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
            // A lost race on the platform key: the store's record already
            // has an identity. The throw stays written out here, because
            // Plugin Check reads a factory's return in a throw as output.
            if (DuplicateKeyError::matches($e, Fields::PLATFORM_KEY_INDEX)) {
                throw new DuplicateEntryException('This store customer already has an identity in Siren.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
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
            // A lost race on the platform key: the store's record already
            // has an identity. The throw stays written out here, because
            // Plugin Check reads a factory's return in a throw as output.
            if (DuplicateKeyError::matches($e, Fields::PLATFORM_KEY_INDEX)) {
                throw new DuplicateEntryException('This store customer already has an identity in Siren.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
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
