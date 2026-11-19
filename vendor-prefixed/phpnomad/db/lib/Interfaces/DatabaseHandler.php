<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;

/** A database-backed datastore handler that can be cloned for one operation. */
interface DatabaseHandler
{
    public function getDatabaseTable(): Table;

    public function getDatabaseServiceProvider(): DatabaseServiceProvider;

    public function cloneForOperation(DatabaseServiceProvider $serviceProvider): DatabaseHandler;
}
