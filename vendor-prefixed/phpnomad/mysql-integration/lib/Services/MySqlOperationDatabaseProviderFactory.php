<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Services;

use Siren\Vendor\PHPNomad\Database\Interfaces\DatabaseHandler;
use Siren\Vendor\PHPNomad\Database\Interfaces\OperationDatabaseProviderFactory;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\OperationCacheableService;
use Siren\Vendor\PHPNomad\Database\Services\OperationEventStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\ProvidesOperationBuilders;

/** Creates fresh MySQL builders for one operation-bound handler. */
final class MySqlOperationDatabaseProviderFactory implements OperationDatabaseProviderFactory
{
    private ProvidesOperationBuilders $coordinator;

    public function __construct(ProvidesOperationBuilders $coordinator)
    {
        $this->coordinator = $coordinator;
    }

    public function create(
        DatabaseHandler $handler,
        QueryStrategy $queryStrategy,
        OperationCacheableService $cache,
        OperationEventStrategy $events
    ): DatabaseServiceProvider {
        [$queryBuilder, $clauseBuilder] = $this->coordinator->createOperationBuilders($queryStrategy);

        return $handler->getDatabaseServiceProvider()->forOperation(
            $queryStrategy,
            $queryBuilder,
            $clauseBuilder,
            $cache,
            $events
        );
    }
}
