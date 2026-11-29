<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Rest;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * Backing table for RateLimitMiddleware. Resolves through the app's database
 * prefix configuration like every other Table; apps needing a different name
 * bind a subclass.
 */
class RateLimitsTable extends Table
{
    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'rate_limits';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'rate_limits';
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
            new Column('identifier', 'VARCHAR', [64], 'NOT NULL'),
            new Column('request_time', 'INT', [11], 'NOT NULL'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['identifier', 'request_time'], 'idx_identifier_time', 'INDEX'),
        ];
    }

    public function getSingularUnprefixedName(): string
    {
        return 'rate_limit';
    }
}
