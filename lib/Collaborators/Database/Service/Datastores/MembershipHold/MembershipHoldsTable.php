<?php

namespace Siren\Collaborators\Database\Service\Datastores\MembershipHold;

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
 * The history of every membership in a program, a distributor or a
 * collaborator group: one row per reason a collaborator is or was in one.
 *
 * One table serves all three kinds, so the history of a person reads from
 * one place and programs, which every edition ships, need nothing from the
 * paid domains. The membership rows themselves stay where they are, and no
 * reader of membership reads this table to decide who earns or is paid.
 *
 * Scoped to the organization on Siren Cloud, as the membership rows are.
 *
 * @see \Siren\Collaborators\Core\Models\MembershipHold
 */
class MembershipHoldsTable extends Table
{
    use HasTenantColumns;

    public const OPEN_KEY_INDEX = 'open_hold_per_cause_unique';

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        /** @phpstan-ignore staticMethod.notFound (parent Table::__construct exists; PHPStan abstract-constructor false-positive, the same one CreditHoldsTable carries) */
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'membershipHolds';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'membershipHold';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'mh';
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
            new Column('collaboratorId', 'BIGINT', [], 'NOT NULL'),
            // program, distributor or collaborator_group.
            new Column('placeType', 'VARCHAR', [32], 'NOT NULL'),
            new Column('placeId', 'BIGINT', [], 'NOT NULL'),
            // What put them there, and its record where it has one.
            new Column('source', 'VARCHAR', [32], 'NOT NULL'),
            new Column('sourceId', 'BIGINT', [], 'DEFAULT NULL'),
            // Null only for a hold standing for a membership from before
            // holds were kept.
            new Column('startedAt', 'DATETIME', [], 'DEFAULT NULL'),
            // The end the membership was given, if any.
            new Column('endsAt', 'DATETIME', [], 'DEFAULT NULL'),
            // When this hold let go, what ended it, and its record. Null
            // while the hold holds.
            new Column('endedAt', 'DATETIME', [], 'DEFAULT NULL'),
            new Column('endSource', 'VARCHAR', [32], 'DEFAULT NULL'),
            new Column('endSourceId', 'BIGINT', [], 'DEFAULT NULL'),
            // The chain depth of the cause that opened it and of the one that ended it.
            new Column('depth', 'INT', [], 'DEFAULT NULL'),
            new Column('endDepth', 'INT', [], 'DEFAULT NULL'),
            // "source:sourceId" while the hold is open, NULL once it ends. The
            // unique index below keeps one open hold per cause per membership,
            // so two identical adds write one hold.
            new Column('openKey', 'VARCHAR', [80], 'DEFAULT NULL'),
            // When everything this ending called for was done. A removal
            // writes it with the end. The enroller slice, which ends one hold
            // at a time, writes it after the row delete and the announcement.
            new Column('finishedAt', 'DATETIME', [], 'DEFAULT NULL'),
            // For the enroller slice, which retries an ending: how often finishing it
            // failed, when it may be tried again, the last error, and when it
            // was given up on, as the queued items table keeps them.
            new Column('attempts', 'INT', [11], 'NOT NULL DEFAULT 0'),
            new Column('nextAttemptAt', 'DATETIME', [], 'DEFAULT NULL'),
            new Column('lastError', 'TEXT', [], 'DEFAULT NULL'),
            new Column('deadAt', 'DATETIME', [], 'DEFAULT NULL'),
            // The membership row's own fields, kept on the holds a removal
            // ended when it deleted the row.
            new Column('rowData', 'TEXT', [], 'DEFAULT NULL'),
            // For the enroller slice, which puts a removed membership back:
            // the ended hold it reopened as this one.
            new Column('restoredFromId', 'BIGINT', [], 'DEFAULT NULL'),
            // When the hold was written, as every table keeps it.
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
            // A person's history, and the open holds of a person in a place.
            new Index(['collaboratorId', 'placeType', 'placeId'], 'collaborator_place_index', 'INDEX'),
            // Who a place holds, for readers of a place's history.
            new Index(['placeType', 'placeId'], 'place_index', 'INDEX'),
            // For the time limit run: open holds whose end has come, and
            // endings left unfinished. Scoped to the organization, as the
            // open key is, so one org's read on Siren Cloud never walks
            // another org's holds.
            new Index($this->tenantColumns->scopeIndex(['endedAt', 'endsAt']), 'open_end_index', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['finishedAt', 'endedAt']), 'unfinished_index', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['collaboratorId', 'placeType', 'placeId', 'openKey']), self::OPEN_KEY_INDEX, 'UNIQUE'),
        ]);
    }
}
