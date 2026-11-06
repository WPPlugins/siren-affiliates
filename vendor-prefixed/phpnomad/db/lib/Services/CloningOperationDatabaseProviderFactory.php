<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Services;

use Siren\Vendor\PHPNomad\Database\Interfaces\DatabaseHandler;
use Siren\Vendor\PHPNomad\Database\Interfaces\OperationDatabaseProviderFactory;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;

/** Default factory for adapters whose builders can be safely cloned. */
class CloningOperationDatabaseProviderFactory implements OperationDatabaseProviderFactory
{
    public function create(
        DatabaseHandler $handler,
        QueryStrategy $queryStrategy,
        OperationCacheableService $cache,
        OperationEventStrategy $events
    ): DatabaseServiceProvider {
        return $handler->getDatabaseServiceProvider()->forOperation(
            $queryStrategy,
            null,
            null,
            $cache,
            $events
        );
    }
}
