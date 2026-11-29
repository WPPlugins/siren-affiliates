<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\RestStrategy;

/**
 * The WordPress strategies that replace one of the vendor's WordPress
 * strategies and need the platform's own bindings to build. Packet S4-F5.
 *
 * Today that is {@see UnitOfWorkRestStrategy}, bound to
 * `PHPNomad\Rest\Interfaces\RestStrategy`. It builds from the vendor's
 * WordPress `Response`, which the vendor's WordPressInitializer binds, and
 * from `HasRestNamespace`, which `Siren\WordPress\Core\Strategies\Initializer`
 * binds. Both load in `Siren\Application\Application`'s base dependencies,
 * where the vendor binds its own REST strategy too. This initializer loads
 * there, right after `Siren\WordPress\Core\Strategies\Initializer` and
 * before `Siren\Module\Core\Initializer`, so its binding replaces the
 * vendor's and the strategy exists only where what it needs does.
 *
 * Not in `Siren\WordPress\Integration\Loader`. That loader is one of the
 * application's module loaders, which tests such as
 * ConnectedSiteCompositionTest and WordPressCompositionTest boot on
 * `Siren\Testing\TestingInitializer` in place of the base dependencies. The
 * testing initializer stands in for the platform with its own simple REST
 * strategy and binds neither `Response` nor `HasRestNamespace`, so a binding
 * there replaced the stand-in with a strategy the tests can't build, and 28
 * of them failed with "Failed to load Siren\Collaborators\Rest\Service\Initializer".
 *
 * Not in `Siren\WordPress\Core\Strategies\Initializer`. Its namespace is in
 * the Core layer, and naming a class in this one, the Platform layer, fails
 * the stack elevator's `coreDependsOnPlatform` rule.
 *
 * {@see getClassDefinitions()} returns
 * `[UnitOfWorkRestStrategy::class => RestStrategy::class]` and nothing else.
 * Packet S4-F5 also:
 *
 * - lists this initializer in the application's base dependencies, through a
 *   new `protected function getBaseInitializers(): array` on
 *   `Siren\Application\Application` that returns, in order,
 *   PHPNomad's core initializer, the vendor's WordPressInitializer,
 *   `Siren\WordPress\Core\Strategies\Initializer`, this initializer and
 *   `Siren\Module\Core\Initializer`, and which `initBaseDependencies()`
 *   boots in place of its inline list,
 * - lists it after `Siren\WordPress\Core\Strategies\Initializer` in the roots
 *   of `bin/build-lib/boot-connector.php` and
 *   `bin/build-lib/list-edition-controllers.php`, which copy the Siren base
 *   initializers by hand, so the connector check loads what it names,
 * - takes the binding out of `Siren\WordPress\Core\Strategies\Initializer`.
 */
class Initializer implements HasClassDefinitions
{
    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [
            UnitOfWorkRestStrategy::class => RestStrategy::class,
        ];
    }
}
