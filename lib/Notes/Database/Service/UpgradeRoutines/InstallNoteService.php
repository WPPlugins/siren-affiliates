<?php

namespace Siren\Notes\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Notes\Database\Service\Datastores\Note\NotesTable;
use Siren\Notes\Database\Service\Datastores\NoteSource\NoteSourcesTable;

class InstallNoteService implements UpgradeRoutine
{
    use CanInstallTables;

    protected InstanceProvider $container;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            NotesTable::class,
            NoteSourcesTable::class,
        ];
    }

    public static function getTargetVersion(): string
    {
        return '1.4.2';
    }

    /**
     * Executes the upgrade routine to install the Notes service tables.
     *
     * Creates the required database tables for the Notes service as part of the upgrade to version 1.4.2.
     *
     * @return void
     */
    public function up(): void
    {
        $this->createTables();
    }
}