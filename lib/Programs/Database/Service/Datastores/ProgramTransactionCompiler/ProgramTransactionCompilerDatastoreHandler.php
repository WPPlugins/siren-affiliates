<?php

namespace Siren\Programs\Database\Service\Datastores\ProgramTransactionCompiler;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastoreHandler as ProgramTransactionCompilerDatastoreHandlerInterface;
use Siren\Programs\Core\Models\Adapters\ProgramTransactionCompilerAdapter;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;

class ProgramTransactionCompilerDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements ProgramTransactionCompilerDatastoreHandlerInterface
{

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        ProgramTransactionCompilersTable  $table,
        ProgramTransactionCompilerAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = ProgramTransactionCompiler::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    /**
     * @param int $programId
     * @return ProgramTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public function getProgramTransactionCompilers(int $programId): array
    {
        return $this->andWhere([['column' => 'programId', 'operator' => '=', 'value' => $programId]]);
    }
}