<?php

namespace Siren\Utilities\Service\Datastores\Lock;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Short-lived lock rows, one per locked key, for {@see \Siren\Utilities\Service\Services\LockService}.
 *
 * Store credit introduced the table, so it keeps the name `creditLocks`
 * that every released site already has. Every edition creates and uses it:
 * the code datastore locks each code it writes.
 */
class LocksTable extends Table
{
    use HasTenantColumns;

    /**
     * The org-scoped unique index on lockKey. Databases installed before it
     * hold LEGACY_LOCK_KEY_INDEX, which spans every org, so one org's lock,
     * live or stale, refused the same key in another org whose reads cannot
     * see it.
     *
     * @see \Siren\SaaS\Database\CreditKeyIndexInstaller
     */
    public const LOCK_KEY_INDEX = 'lock_key_org_unique';
    public const LEGACY_LOCK_KEY_INDEX = 'lock_key_unique';

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        /** @phpstan-ignore staticMethod.notFound (parent Table::__construct exists; PHPStan abstract-constructor false-positive, the same one CreditEntriesTable carries) */
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'creditLocks';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'cl';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /**
     * @inheritDoc
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('lockKey', 'VARCHAR', [191], 'NOT NULL'),
            // Fencing token of the current holder. release() deletes the row
            // only when the caller's token matches, so a slow holder whose TTL
            // expired cannot delete the lock a new owner has since reclaimed.
            new Column('ownerToken', 'VARCHAR', [64], 'NOT NULL'),
            new Column('acquiredAt', 'DATETIME', [], 'NOT NULL'),
            new Column('expiresAt', 'DATETIME', [], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /**
     * @inheritDoc
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            // Portable mutex. The UNIQUE constraint is what makes acquiring a lock
            // atomic: a second INSERT for the same key fails with a duplicate-entry
            // error rather than granting a concurrent lock.
            new Index($this->tenantColumns->scopeIndex(['lockKey']), self::LOCK_KEY_INDEX, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'creditLock';
    }
}
