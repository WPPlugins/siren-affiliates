<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * The durable schedule state: one row per schedule key, holding when it next
 * runs and when it last ran. Tiny and slow-moving — a handful of rows updated
 * on each schedule's cadence, read on every worker tick.
 */
class SchedulesTable extends Table
{
    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'schedules';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'schedules';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            // The Schedule::getKey() value. Unique so INSERT IGNORE dedupes the
            // first-touch row-create and the state stays 1:1 with the schedule.
            new Column('scheduleKey', 'VARCHAR', [191], 'NOT NULL'),
            new Column('nextRunAt', 'DATETIME', null, 'NOT NULL'),
            new Column('lastRunAt', 'DATETIME'),
            (new DateCreatedFactory())->toColumn(),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['scheduleKey'], 'scheduleKeyIndex', 'UNIQUE'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'schedule';
    }
}
