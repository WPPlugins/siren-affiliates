<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\SafeMySql\Integration;

use Siren\Vendor\PHPNomad\Database\Interfaces\CoordinatedQueryStrategy as CoreCoordinatedQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\OperationDatabaseProviderFactory;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy as CoreQueryStrategy;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\CoordinatedDatabaseStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\ProvidesOperationBuilders;
use Siren\Vendor\PHPNomad\MySql\Integration\Services\MySqlOperationDatabaseProviderFactory;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\CoordinatedQueryStrategy;
use Siren\Vendor\PHPNomad\SafeMySql\Integration\Strategies\SafeMySqlCoordinatedDatabaseStrategy;

/** Optional SafeMySQL coordination bindings. Load after the normal MySQL initializer. */
final class SafeMySqlCoordinationInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            SafeMySqlCoordinatedDatabaseStrategy::class => [DatabaseStrategy::class, CoordinatedDatabaseStrategy::class],
            CoordinatedQueryStrategy::class => [CoreQueryStrategy::class, CoreCoordinatedQueryStrategy::class, ProvidesOperationBuilders::class],
            MySqlOperationDatabaseProviderFactory::class => OperationDatabaseProviderFactory::class,
        ];
    }
}
