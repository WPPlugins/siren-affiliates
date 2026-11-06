<?php

namespace Siren\Collaborators\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Database\Service\Datastores\CollaboratorFields\CollaboratorFieldsTable;

/**
 * Creates the collaborator custom fields table on WordPress installs that
 * predate it.
 *
 * New installs get it from {@see \Siren\Collaborators\Database\Service\Installer}.
 * The table creation issues `CREATE TABLE IF NOT EXISTS`, so running it again
 * changes nothing. The SaaS creates every installer's tables on boot.
 */
class CreateCollaboratorFieldsTable implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    /**
     * The release that ships the table. Unreleased routines target the next
     * version, as the other routines waiting for this release do.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.266';
    }

    public function up(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [CollaboratorFieldsTable::class];
    }
}
