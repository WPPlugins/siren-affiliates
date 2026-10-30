<?php

namespace Siren\SignupConversions\Service\Datastores\SignupConversion;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces\SignupConversionDatastoreHandler;
use Siren\SignupConversions\Core\Models\Adapters\SignupConversionAdapter;
use Siren\SignupConversions\Core\Models\SignupConversion;

/**
 * Database handler for signup conversions (not tenant-scoped, written during
 * signup and claimed during sign-in).
 */
class SignupConversionDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements SignupConversionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        SignupConversionsTable  $table,
        SignupConversionAdapter $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = SignupConversion::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
