<?php

namespace Siren\Jobs\Service\Datastores\Job;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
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
 * Unified jobs table. Replaces the per-domain `recipe_import_jobs`
 * table. Tenant-scoped by orgId; `jobId` is the external poll token
 * (opaque 32-char hex, unique). The composite (type, subtype, status)
 * index supports the "is there already a live job of this shape?"
 * guard used at enqueue time.
 *
 * `idempotencyKey` is unique per org, so one key names one job however
 * many requests race to enqueue it. A job enqueued without a key stores
 * NULL, which the index ignores. `attempts` and `nextAttemptDate` carry a
 * retrying job between tries.
 *
 * @see \Siren\Jobs\Service\UpgradeRoutines\AddJobRetryColumns Adds the columns and the index to a table from before them.
 * `claimedUntil` and `claimMark` carry the claim of the task that is running a job.
 *
 * @see \Siren\Jobs\Service\UpgradeRoutines\AddJobClaimColumns Adds the claim columns to a table from before them and gives a running job a claim.
 * @see \Siren\Jobs\Service\UpgradeRoutines\AddJobQueuedCountIndex Adds the index the queued count reads.
 */
class JobsTable extends Table
{
    use HasTenantColumns;

    /** The unique index on the caller-built key. */
    public const IDEMPOTENCY_KEY_INDEX = 'idempotencyKeyIndex';

    /** The index the queued count reads: the jobs of a type and subtype in a status, per org on Siren Cloud. */
    public const QUEUED_COUNT_INDEX = 'queuedCountIndex';

    /** The longest key the column stores as given. A longer one is stored as its hash. */
    public const IDEMPOTENCY_KEY_LENGTH = 191;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'jobs';
    }

    public function getAlias(): string
    {
        return 'j';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('jobId', 'VARCHAR', [64], 'NOT NULL'),
            new Column('type', 'VARCHAR', [50], 'NOT NULL'),
            new Column('subtype', 'VARCHAR', [100], 'NULL'),
            new Column('status', 'VARCHAR', [20], "NOT NULL DEFAULT 'queued'"),
            new Column('totalItems', 'INT', [], 'NOT NULL DEFAULT 0'),
            new Column('processedItems', 'INT', [], 'NOT NULL DEFAULT 0'),
            new Column('failedItems', 'INT', [], 'NOT NULL DEFAULT 0'),
            new Column('payload', 'LONGTEXT', [], 'NOT NULL'),
            new Column('progress', 'LONGTEXT', [], 'NOT NULL'),
            new Column('result', 'LONGTEXT', [], 'NOT NULL'),
            new Column('errorMessage', 'TEXT', [], 'NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
            new Column('completedDate', 'DATETIME', [], 'NULL'),
            new Column('attempts', 'INT', [], 'NOT NULL DEFAULT 0'),
            new Column('nextAttemptDate', 'DATETIME', [], 'NULL'),
            new Column('idempotencyKey', 'VARCHAR', [self::IDEMPOTENCY_KEY_LENGTH], 'NULL'),
            new Column('claimedUntil', 'DATETIME', [], 'NULL'),
            new Column('claimMark', 'VARCHAR', [32], 'NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['jobId'], 'jobIdIndex', 'UNIQUE'),
            new Index(['type', 'subtype', 'status'], 'liveJobIndex', 'INDEX'),
            new Index(['status'], 'statusIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['type', 'subtype', 'status']), self::QUEUED_COUNT_INDEX, 'INDEX'),
            // One per org on the SaaS, where scopeIndex() puts orgId first.
            new Index($this->tenantColumns->scopeIndex(['idempotencyKey']), self::IDEMPOTENCY_KEY_INDEX, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'job';
    }
}
