<?php

namespace Siren\Memberships\Service\Datastores\Membership;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastoreHandler;
use Siren\Memberships\Core\Models\Adapters\MembershipAdapter;
use Siren\Memberships\Core\Models\Membership;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Database handler for memberships, tenant-scoped by orgId.
 *
 * Memberships are tenant-scoped so queries for "members of this site"
 * auto-filter by orgId from the current tenant context.
 *
 * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler
 */
class MembershipDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MembershipDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MembershipsTable        $table,
        MembershipAdapter       $adapter,
        TableSchemaService      $tableSchemaService,
        TenantScopingStrategy   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Membership::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * Gets a membership by user ID and site ID.
     *
     * Bypasses tenant scoping to look up by explicit userId + orgId combination.
     *
     * @param int $userId
     * @param int $orgId
     * @return Membership
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function getByUserAndOrg(int $userId, int $orgId): Membership
    {
        $results = $this->unscopedWhere(
            [
                [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'userId', 'operator' => '=', 'value' => $userId],
                        ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
                    ]
                ]
            ],
            1
        );

        if (empty($results)) {
            throw new \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException(\esc_html('Membership not found for user ' . $userId . ' on site ' . $orgId));
        }

        return $results[0];
    }

    /**
     * Gets all memberships for a given user, bypassing tenant scoping.
     *
     * Uses unscopedWhere() to query without the automatic orgId filter,
     * since this needs to find memberships across all orgs.
     *
     * @param int $userId
     * @return \Siren\Memberships\Core\Models\Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     *
     * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler::unscopedWhere
     */
    public function getByUser(int $userId): array
    {
        return $this->unscopedWhere(
            [
                [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'userId', 'operator' => '=', 'value' => $userId],
                    ]
                ]
            ]
        );
    }

    /**
     * Gets all memberships belonging to a given organization.
     *
     * Queries by an explicit orgId via unscopedWhere() so the result does not
     * depend on the ambient tenant context — the caller names the org.
     *
     * @param int $orgId
     * @return \Siren\Memberships\Core\Models\Membership[]
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     *
     * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler::unscopedWhere
     */
    public function getByOrg(int $orgId): array
    {
        $results = $this->unscopedWhere(
            [
                [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
                    ]
                ]
            ]
        );

        return array_values(array_filter($results, fn($membership) => $membership instanceof Membership));
    }
}
