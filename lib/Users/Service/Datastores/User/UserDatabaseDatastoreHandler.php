<?php

namespace Siren\Users\Service\Datastores\User;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastoreHandler;
use Siren\Users\Core\Models\Adapters\UserAdapter;
use Siren\Users\Core\Models\User;

/**
 * Database handler for global users (not tenant-scoped).
 *
 * Users are global — one account per email across all sites.
 * Authorization is handled by the Memberships domain.
 *
 * @see \Siren\Memberships\Service\Datastores\Membership\MembershipDatabaseDatastoreHandler
 */
class UserDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements UserDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        UsersTable              $table,
        UserAdapter             $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = User::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
