<?php

namespace Siren\Memberships\Service\Datastores\OrgInvite;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastoreHandler;
use Siren\Memberships\Core\Models\Adapters\OrgInviteAdapter;
use Siren\Memberships\Core\Models\OrgInvite;

/**
 * Database handler for org invites (not tenant-scoped — redeemed pre-auth).
 */
class OrgInviteDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OrgInviteDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        OrgInvitesTable         $table,
        OrgInviteAdapter        $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OrgInvite::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
