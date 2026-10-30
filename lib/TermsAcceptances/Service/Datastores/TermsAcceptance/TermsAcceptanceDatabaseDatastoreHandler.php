<?php

namespace Siren\TermsAcceptances\Service\Datastores\TermsAcceptance;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastoreHandler;
use Siren\TermsAcceptances\Core\Models\Adapters\TermsAcceptanceAdapter;
use Siren\TermsAcceptances\Core\Models\TermsAcceptance;

/**
 * Database handler for terms acceptances (not tenant-scoped, written before
 * the person has a session).
 */
class TermsAcceptanceDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements TermsAcceptanceDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TermsAcceptancesTable   $table,
        TermsAcceptanceAdapter  $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = TermsAcceptance::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
