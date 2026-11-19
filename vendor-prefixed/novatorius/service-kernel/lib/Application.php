<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Core\Facades\Event;
use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Di\Container\Container;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider as InstanceProviderInterface;
use Siren\Vendor\PHPNomad\Loader\Bootstrapper;
use Siren\Vendor\PHPNomad\MySql\Integration\Facades\Database;
use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\SafeMySql\Integration\Strategies\SafeMySqlAtomicOperationStrategy;
use Siren\Vendor\PHPNomad\SafeMySql\Integration\Strategies\SafeMySqlDatabaseStrategy;
use Siren_Vendor_SafeMySQL as SafeMySQL;

/**
 * Boot skeleton for a MySQL-backed PHPNomad service: constructs the DI
 * container, binds the SafeMySQL database strategies, wires the facades,
 * loads the app-provided initializers, and broadcasts Ready.
 *
 * Subclasses control the full initializer list (including where any
 * additional initializers passed to boot() land in the ordering).
 */
abstract class Application
{
    protected Container $container;
    protected SafeMySQL $db;

    public function __construct()
    {
        $this->container = new Container();
    }

    public function getContainer(): Container
    {
        return $this->container;
    }

    public function boot(array $mysqlConfig, array $additionalInitializers = []): void
    {
        $this->db = new SafeMySQL($mysqlConfig);

        $this->container->bindFactory(
            InstanceProviderInterface::class,
            fn() => $this->container
        );

        // The app's one connection. Strategies the container autowires, such
        // as SafeMySqlCoordinatedDatabaseStrategy, would otherwise get a new,
        // unconfigured SafeMySQL.
        $this->container->bindFactory(
            SafeMySQL::class,
            fn() => $this->db
        );

        $this->container->bindFactory(
            DatabaseStrategy::class,
            fn() => new SafeMySqlDatabaseStrategy($this->db)
        );

        $this->container->bindFactory(
            AtomicOperationStrategy::class,
            fn() => new SafeMySqlAtomicOperationStrategy($this->db)
        );

        InstanceProvider::instance()->setContainer($this->container);
        Event::instance()->setContainer($this->container);
        Database::instance()->setContainer($this->container);

        $bootstrapper = new Bootstrapper(
            $this->container,
            ...$this->getInitializers($additionalInitializers)
        );

        $bootstrapper->load();

        Event::broadcast(new Ready());
    }

    /**
     * The complete, ordered initializer list for this application.
     *
     * @param array $additionalInitializers Extra initializers passed to
     *   boot() — the subclass decides where these land in the ordering.
     */
    abstract protected function getInitializers(array $additionalInitializers = []): array;
}
