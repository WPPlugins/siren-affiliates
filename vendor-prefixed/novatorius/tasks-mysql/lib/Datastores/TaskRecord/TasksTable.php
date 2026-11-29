<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

class TasksTable extends Table
{
    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'tasks';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'tasks';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('type', 'VARCHAR', [50], 'NOT NULL'),
            new Column('lane', 'VARCHAR', [30], 'NOT NULL', "DEFAULT 'default'"),
            new Column('payload', 'TEXT', null, 'NOT NULL'),
            new Column('status', 'VARCHAR', [20], 'NOT NULL'),
            new Column('attempts', 'INT', [11], 'NOT NULL', 'DEFAULT 0'),
            new Column('maxAttempts', 'INT', [11], 'NOT NULL', 'DEFAULT 3'),
            new Column('priority', 'INT', [11], 'NOT NULL', 'DEFAULT 0'),
            // Scheduler's predicted wall-seconds for this task, stamped at
            // dispatch by tasks that carry a HasEstimatedSeconds estimate.
            // Nullable: tasks with no cost model (or dispatched before the
            // estimate existed) leave it NULL. Lets the planner sort, filter,
            // pack, and finish-align without re-deriving cost.
            new Column('estimatedSeconds', 'DECIMAL', [12, 3]),
            // The resource this task contends for (for inference, the model),
            // stamped by tasks that carry a HasResourceKey. Lets the scheduler
            // group the pending window into a per-model work histogram. Nullable.
            new Column('resourceKey', 'VARCHAR', [64]),
            new Column('lastError', 'TEXT'),
            new Column('availableAt', 'DATETIME'),
            new Column('claimedAt', 'DATETIME'),
            new Column('completedAt', 'DATETIME'),
            (new DateCreatedFactory())->toColumn()
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['lane', 'status', 'availableAt'], 'claimIndex', 'INDEX'),
            new Index(['status', 'claimedAt'], 'statusClaimedAtIndex', 'INDEX'),
            new Index(['type'], 'typeIndex', 'INDEX'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'task';
    }
}
