<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies\RestStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Core\Interfaces\UnitOfWork;
use WP_REST_Request;

/**
 * WordPress's REST strategy, with a route marked
 * {@see \Siren\Core\Interfaces\RunsInUnitOfWork} run inside the bound
 * {@see UnitOfWork}, as Siren Cloud's REST strategy runs it
 * ({@see \Siren\SaaS\Strategies\RestStrategy}). Packets S4-F2 and S4-F5.
 *
 * It lives in the WordPress integration layer because it extends the
 * vendor's WordPress REST strategy, and only that layer may depend on the
 * platform. Its namespace has no Core segment, so the stack elevator's
 * `coreDependsOnPlatform` rule does not apply, as it does not to
 * {@see \Siren\WordPress\Integration\Loader}, which binds the vendor's
 * WordPress fetch strategy. Packet S4-F5 moves the built class here from
 * `Siren\WordPress\Core\Strategies`, where full phpstan fails on it five
 * times, and adds no baseline entry.
 *
 * WordPress binds {@see \Siren\Core\Services\PassthroughUnitOfWork}, which
 * has no transaction, so nothing here is undone. What the unit gives a
 * marked route on WordPress is the moment work held through
 * {@see UnitOfWork::afterCommit()} runs: once the controller and its
 * interceptors have written, the same moment it runs on Siren Cloud. The
 * enroller engine is one such holder. Without this, held work ran inside
 * the controller, and the collaborator edit form's program list, which an
 * interceptor's listener writes later, wiped what an enroller had added.
 *
 * - {@see handleRequest()} runs `parent::handleRequest()` inside
 *   `$this->unitOfWork->run()` for a marked controller, and calls it
 *   directly for any other. The parent runs the middleware the permission
 *   check left, the controller and its interceptors, turns a
 *   `RestException` or an `Exception` into its answer, and builds the
 *   WordPress response, so all of that is inside the run. Held work runs
 *   when the run ends, before the response goes back to WordPress.
 * - The override reaches a request only because the vendor's route
 *   callback, registered in `registerRoute()`, calls
 *   `$this->handleRequest()`. A vendor release that made that method
 *   private or renamed it would bypass the override silently, so
 *   UnitOfWorkRestStrategyTest runs the callback `registerRoute()` hands
 *   `register_rest_route()` and checks the unit opens for a marked route
 *   and not for any other.
 * - No commit check is passed. The passthrough unit would not ask it, and
 *   an error answer on WordPress has written whatever it wrote.
 * - An `\Error` the parent lets through still ends the run, so the held
 *   work runs, and then the `\Error` goes on to WordPress as before.
 * - A failure in held work is the unit's to catch and log
 *   ({@see \Siren\Core\Services\PassthroughUnitOfWork}). It never changes
 *   the answer.
 * - Everything else is the vendor strategy's: routes, permission checks,
 *   middleware and the response shapes are unchanged.
 *
 * Bound to `PHPNomad\Rest\Interfaces\RestStrategy` in
 * {@see Initializer}, which loads in the application's base dependencies
 * after the vendor's WordPressInitializer, which binds the vendor's REST
 * strategy and the `Response` this one needs, and after
 * `Siren\WordPress\Core\Strategies\Initializer`, which binds the
 * `HasRestNamespace` it needs. No later loader binds a REST strategy on any
 * WordPress build, so its binding wins in every edition and the connector,
 * and it exists only where what it needs does. That initializer's docblock
 * says why the binding is not in `Siren\WordPress\Integration\Loader`. The
 * binding leaves `Siren\WordPress\Core\Strategies\Initializer`. The class
 * ships in every WordPress build, so no build list names it.
 *
 * S4-F5 deletes the class at `lib/WordPress/Core/Strategies/` and its test
 * file `tests/WordPress/Core/Strategies/UnitOfWorkRestStrategyTest.php`,
 * whose tests the new test file carries over against this class.
 */
class UnitOfWorkRestStrategy extends RestStrategy
{
    public function __construct(
        HasRestNamespace $restNamespaceProvider,
        Response $response,
        CurrentUserResolverStrategy $currentUserResolverStrategy,
        LoggerStrategy $loggerStrategy,
        protected UnitOfWork $unitOfWork
    ) {
        parent::__construct($restNamespaceProvider, $response, $currentUserResolverStrategy, $loggerStrategy);
    }

    /**
     * @inheritDoc
     * @return object The response the parent builds for WordPress.
     */
    protected function handleRequest(Controller $controller, Request $request, ?WP_REST_Request $wpRequest = null)
    {
        if (!$controller instanceof RunsInUnitOfWork) {
            return parent::handleRequest($controller, $request, $wpRequest);
        }

        return $this->unitOfWork->run(fn() => parent::handleRequest($controller, $request, $wpRequest));
    }
}
