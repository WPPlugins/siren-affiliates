<?php

namespace Siren\Core\Support;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;

/**
 * Syncs a table's columns and removes the ones its definition no longer
 * declares.
 *
 * The MySQL column sync adds and changes columns, and keeps a column the
 * definition dropped. Removing it is a separate call on that strategy. The
 * WordPress column sync removes it as part of the ordinary sync and has no
 * separate call. An upgrade routine that exists to retire a column syncs
 * through here, so the column goes on either platform.
 *
 * Only a routine that knows the definition is final for the table should use
 * this. The ordinary sync keeps an undeclared column because a database can
 * run ahead of the code that reads it, as during a rollback.
 */
final class RetiredColumns
{
    public static function sync(TableUpdateStrategy $strategy, Table $table): void
    {
        if (method_exists($strategy, 'syncColumnsAllowingDrops')) {
            $strategy->syncColumnsAllowingDrops($table);

            return;
        }

        $strategy->syncColumns($table);
    }
}
