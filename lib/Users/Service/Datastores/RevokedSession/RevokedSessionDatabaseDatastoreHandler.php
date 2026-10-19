<?php

namespace Siren\Users\Service\Datastores\RevokedSession;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastoreHandler;
use Siren\Users\Core\Models\Adapters\RevokedSessionAdapter;
use Siren\Users\Core\Models\RevokedSession;

/**
 * Database handler for revoked sessions (not tenant-scoped).
 *
 * The revocation list is global — a jti identifies one token regardless of
 * which org's session it carried.
 */
class RevokedSessionDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements RevokedSessionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider  $serviceProvider,
        RevokedSessionsTable     $table,
        RevokedSessionAdapter    $adapter,
        TableSchemaService       $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = RevokedSession::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
