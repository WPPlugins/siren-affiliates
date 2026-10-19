<?php

namespace Siren\Programs\Database\Service\Datastores\ProgramPostConversionAction;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastoreHandler as ProgramPostConversionActionDatastoreHandlerInterface;
use Siren\Programs\Core\Models\Adapters\ProgramPostConversionActionAdapter;
use Siren\Programs\Core\Models\ProgramPostConversionAction;

class ProgramPostConversionActionDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramPostConversionActionDatastoreHandlerInterface
{
    public function __construct(
        DatabaseServiceProvider                 $serviceProvider,
        ProgramPostConversionActionsTable       $table,
        ProgramPostConversionActionAdapter      $adapter,
        TableSchemaService                      $tableSchemaService,
        TenantScopingStrategy                   $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->model = ProgramPostConversionAction::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    public function getActionsForProgram(int $programId): array
    {
        return $this->andWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $programId],
        ]);
    }
}
