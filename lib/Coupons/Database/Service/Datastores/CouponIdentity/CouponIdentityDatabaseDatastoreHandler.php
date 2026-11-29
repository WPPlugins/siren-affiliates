<?php

namespace Siren\Coupons\Database\Service\Datastores\CouponIdentity;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastoreHandler;
use Siren\Coupons\Core\Models\Adapters\CouponIdentityAdapter;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\LiveIdentityMatch;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Siren\StoreRecords\Service\Services\LiveIdentityMatchGuard;

/**
 * Stores coupon identities, and holds every writer to the two rules that
 * make one store coupon one row.
 *
 * - **The platform key.** One row for each `(propertyId, integration,
 *   platformId)` once the store's id is known. The unique index enforces it,
 *   and a lost race reports as {@see DuplicateEntryException}.
 * - **Live codes.** Among live identities at one store, a code or binding
 *   code belongs to one identity. A deleted identity keeps its code, so no
 *   index can say this. Creates, and updates that change a code, the store or
 *   the deleted flag, run through {@see LiveIdentityMatchGuard}, which checks
 *   and writes under a lock on each code. A conflict reports as
 *   {@see LiveMatchTakenException}.
 *
 * An unknown store id is stored as NULL, never the empty string, so it never
 * takes the platform key.
 */
class CouponIdentityDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CouponIdentityDatastoreHandler
{
    /** The lock namespace for coupon codes. */
    public const KIND = 'coupon';

    /** The fields whose change can make a new claim on a code at a store. */
    protected const CLAIM_FIELDS = [...CouponIdentity::MATCH_COLUMNS, Fields::PROPERTY_ID, Fields::INTEGRATION, Fields::DELETED];

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CouponIdentitiesTable $table,
        CouponIdentityAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected LiveIdentityMatchGuard $liveMatches
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = CouponIdentity::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * @throws LiveMatchTakenException When another live identity at the store holds the code or binding code.
     * @throws DuplicateEntryException When the store's coupon already has an identity.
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
     * @throws LiveMatchTakenException When the change makes the identity claim a code another live identity at the store holds.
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

        /** @var CouponIdentity $current */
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
        return new LiveIdentityMatch(
            self::KIND,
            (int) ($row[Fields::PROPERTY_ID] ?? Fields::EVERY_PROPERTY),
            (string) ($row[Fields::INTEGRATION] ?? Fields::EVERY_INTEGRATION),
            CouponIdentity::MATCH_COLUMNS,
            array_map(fn (string $column) => (string) ($row[$column] ?? ''), CouponIdentity::MATCH_COLUMNS),
            !(bool) (int) ($row[Fields::DELETED] ?? 0),
            $identityId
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
                throw new DuplicateEntryException('This store coupon already has an identity in Siren.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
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
                throw new DuplicateEntryException('This store coupon already has an identity in Siren.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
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
