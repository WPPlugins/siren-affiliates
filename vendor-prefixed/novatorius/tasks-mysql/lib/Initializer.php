<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\TaskRecordDatastore;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\TaskRecordDatabaseDatastoreHandler;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastore as TaskRecordDatastoreInterface;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastoreHandler;
use Siren\Vendor\Novatorius\Tasks\MySql\Idempotency\MySqlIdempotencyStore;
use Siren\Vendor\Novatorius\Tasks\MySql\Services\MySqlTaskStrategy;

class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            TaskRecordDatastore::class => TaskRecordDatastoreInterface::class,
            TaskRecordDatabaseDatastoreHandler::class => TaskRecordDatastoreHandler::class,
            MySqlIdempotencyStore::class => IdempotencyStore::class,
            MySqlTaskStrategy::class => TaskStrategy::class,
        ];
    }
}
