<?php

namespace Siren\Inbound\Service\Datastores\InboundConnectionRecord;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Inbound\Core\Datastores\InboundConnectionRecord\Interfaces\InboundConnectionRecordDatastore;
use Siren\Inbound\Core\Models\Adapters\InboundConnectionRecordAdapter;
use Siren\Inbound\Core\Models\InboundConnectionRecord;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant scoped, except the two lookups that find the owning org.
 *
 * @see \Siren\SaaS\Auth\InboundTokenAuthMiddleware
 * @see \Siren\SaaS\Auth\StorefrontVisitAuthMiddleware
 */
class InboundConnectionRecordDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements InboundConnectionRecordDatastore
{
    public function __construct(
        DatabaseServiceProvider        $serviceProvider,
        InboundConnectionsTable        $table,
        InboundConnectionRecordAdapter $adapter,
        TableSchemaService             $tableSchemaService,
        TenantScopingStrategy          $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = InboundConnectionRecord::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function findOwnerByToken(string $token): ?InboundConnectionRecord
    {
        return $this->ownerWhere([['column' => 'token', 'operator' => '=', 'value' => $token]], 'token', $token);
    }

    /** @inheritDoc */
    public function findOwnerByStorefrontKey(string $sourceSlug, string $storefrontKey): ?InboundConnectionRecord
    {
        return $this->ownerWhere([
            ['column' => 'sourceSlug', 'operator' => '=', 'value' => $sourceSlug],
            ['column' => 'storefrontKey', 'operator' => '=', 'value' => $storefrontKey],
            ['column' => 'mode', 'operator' => '=', 'value' => 'live'],
        ], 'storefrontKey', $storefrontKey);
    }

    /** @inheritDoc */
    public function forgetCachedConnection(int $id): void
    {
        $this->forgetCachedCompound(['id' => $id]);
    }

    /** @inheritDoc */
    public function orgIdsWithConnections(): array
    {
        $rows = $this->serviceProvider->queryStrategy->query(
            $this->serviceProvider->queryBuilder->from($this->table)->select('orgId')->groupBy('orgId')
        );

        return array_values(array_map(fn(array $row): int => (int) $row['orgId'], $rows));
    }

    /**
     * Looks the row up with tenant scoping off, and compares the matched
     * value in PHP so the match is case exact whatever the column collation.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $clauses
     * @throws DatastoreErrorException
     */
    protected function ownerWhere(array $clauses, string $compareColumn, string $expected): ?InboundConnectionRecord
    {
        $rows = $this->unscopedWhere([['type' => 'AND', 'clauses' => $clauses]], 1);

        if ($rows === [] || !$rows[0] instanceof InboundConnectionRecord) {
            return null;
        }

        $record = $rows[0];
        $actual = $compareColumn === 'token' ? $record->getToken() : (string) $record->getStorefrontKey();

        return hash_equals($actual, $expected) ? $record : null;
    }
}
