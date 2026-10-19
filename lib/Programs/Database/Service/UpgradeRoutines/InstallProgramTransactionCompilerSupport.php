<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Database\Service\Datastores\ProgramTransactionCompiler\ProgramTransactionCompilersTable;

class InstallProgramTransactionCompilerSupport implements UpgradeRoutine
{
    use CanInstallTables;

    protected ProgramDatastore $programs;
    protected ProgramTransactionCompilerDatastore $programTransactionCompilers;
    protected LoggerStrategy $logger;

    public function __construct(InstanceProvider $container, ProgramDatastore $programs, ProgramTransactionCompilerDatastore $programTransactionCompilers, LoggerStrategy $logger)
    {
        $this->container = $container;
        $this->logger = $logger;
        $this->programTransactionCompilers = $programTransactionCompilers;
        $this->programs = $programs;
    }

    public static function getTargetVersion(): string
    {
        return '1.2.0';
    }

    /**
     * Installs program transaction compiler support and migrates existing programs to use default compiler settings.
     *
     * Creates the program transaction compilers table if it doesn't exist, then adds default transaction compiler associations (includeLineItems, includeFees, includeDiscounts) for all existing programs to maintain backward compatibility.
     *
     * @return void
     *
     * @see getTablesToInstall()
     * @see setBackcompatDefaults()
     */
    public function up(): void
    {
        $this->createTables();
        $this->setBackcompatDefaults();
    }

    protected function setBackcompatDefaults()
    {
        try {
            $programs = Arr::cast(Arr::pluck($this->programs->findIds([]),'id'), 'int');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return;
        }

        foreach ($programs as $programId) {
            try {
                $this->programTransactionCompilers->create([
                    'programId' => $programId,
                    'transactionCompiler' => 'includeLineItems',
                ]);
                $this->programTransactionCompilers->create([
                    'programId' => $programId,
                    'transactionCompiler' => 'includeFees',
                ]);
                $this->programTransactionCompilers->create([
                    'programId' => $programId,
                    'transactionCompiler' => 'includeDiscounts',
                ]);
            }catch(DuplicateEntryException $e){
                // Already upgraded. Carry on.
            }
        }
    }

    protected function getTablesToInstall(): array
    {
        return [
            ProgramTransactionCompilersTable::class
        ];
    }
}