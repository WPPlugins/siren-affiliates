<?php

namespace Siren\Collaborators\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Database\Service\Datastores\MembershipHold\MembershipHoldsTable;

/**
 * Creates the membership history table on WordPress installs that predate
 * it.
 *
 * It creates a table and touches no membership row. Every program,
 * distributor and group membership a site had stays exactly as it was, with
 * no hold, and reads as held by an unknown cause since an unknown time
 * ({@see \Siren\Collaborators\Core\Services\MembershipLedger::holdsOf()}).
 *
 * New installs get the table from {@see \Siren\Collaborators\Database\Service\Installer}.
 * The table creation issues `CREATE TABLE IF NOT EXISTS`, so running it
 * again changes nothing. Siren Cloud creates every installer's tables on
 * boot.
 */
class CreateMembershipHoldsTable implements UpgradeRoutine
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
        return '3.6.269';
    }

    /**
     * Creates the table through the trait's createTables().
     */
    public function up(): void
    {
        $this->createTables();
    }

    /**
     * The CanInstallTables trait declares it abstract and createTables()
     * reads it, as every other table routine does.
     */
    protected function getTablesToInstall(): array
    {
        return [MembershipHoldsTable::class];
    }
}
