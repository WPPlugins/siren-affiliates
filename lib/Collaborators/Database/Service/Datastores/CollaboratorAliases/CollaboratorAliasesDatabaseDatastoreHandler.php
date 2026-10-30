<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastoreHandler;
use Siren\Collaborators\Core\Models\Adapters\AliasAdapter;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Utilities\Service\Services\LockService;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CollaboratorAliasesDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorAliasesDatastoreHandler
{
    /** Seconds a holder lock lives if its holder dies before releasing it. */
    public const HOLDER_LOCK_TTL = 10;

    /** How many times, and how many microseconds apart, a create tries for the holder lock. */
    protected const HOLDER_LOCK_ATTEMPTS = 40;
    protected const HOLDER_LOCK_WAIT = 25000;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        CollaboratorAliasesTable $table,
        AliasAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping,
        protected LockService $locks
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Alias::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Creates a code, refusing one held under the same plain type in any
     * namespace: `coupon` and `coupon@property:5` alike, since lookups by
     * code match all of them.
     *
     * The unique index covers one exact type only, so the check and the
     * insert run under a lock on the plain type and code. Two writers in
     * different namespaces cannot both pass the check.
     *
     * @throws DuplicateEntryException When the code is held.
     * @throws DatastoreErrorException When another writer holds the lock throughout, or the write fails.
     */
    public function create(array $attributes): DataModel
    {
        $code = (string) ($attributes['code'] ?? '');
        $type = (string) ($attributes['type'] ?? '');
        $lockKey = self::holderLockKey($type, $code);
        $owner = $this->acquireHolderLock($lockKey);

        try {
            if ($this->countWhere([
                ['type' => 'AND', 'clauses' => [['column' => 'code', 'operator' => '=', 'value' => $code]]],
                self::holderTypes($type),
            ]) > 0) {
                throw new DuplicateEntryException('That code is already held for this type.');
            }

            return parent::create($attributes);
        } finally {
            $this->locks->release($lockKey, $owner);
        }
    }

    /**
     * The lock that guards one code of one plain type. Codes compare without
     * case, as the table's collation does.
     */
    public static function holderLockKey(string $type, string $code): string
    {
        return 'alias-holder:' . hash('sha256', self::holderScope($type) . "\0" . mb_strtolower($code));
    }

    /**
     * The type a code is held under. A code is held once across a type's
     * namespaces, so a type loses its Property qualifier. A type that belongs
     * to one inbound source on one Property is its own namespace, so the same
     * code held under the same source on another Property is another record.
     */
    protected static function holderScope(string $type): string
    {
        return ForwardedBinding::isSourceScoped($type) ? $type : ForwardedBinding::unqualify($type);
    }

    /**
     * The condition group that finds who holds a code under a type.
     *
     * @return array{type: string, clauses: array<int, array{column: string, operator: string, value: string}>}
     */
    protected static function holderTypes(string $type): array
    {
        if (ForwardedBinding::isSourceScoped($type)) {
            return ['type' => 'AND', 'clauses' => [['column' => 'type', 'operator' => '=', 'value' => $type]]];
        }

        return ForwardedBinding::anyPropertyGroup('type', ForwardedBinding::unqualify($type));
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function acquireHolderLock(string $lockKey): string
    {
        for ($attempt = 1; $attempt <= self::HOLDER_LOCK_ATTEMPTS; $attempt++) {
            $owner = $this->locks->acquire($lockKey, self::HOLDER_LOCK_TTL);

            if ($owner !== null) {
                return $owner;
            }

            usleep(self::HOLDER_LOCK_WAIT);
        }

        throw new DatastoreErrorException('Another request is saving the same code. Please try again.');
    }
}
