<?php

namespace Siren\WordPress\Core\Listeners;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\WordPress\Core\Providers\DispatchedRestRouteProvider;
use WP_REST_Request;

/**
 * Records the URL parameters of each REST route WordPress dispatches, so
 * a permission check can read the route's own values.
 *
 * `rest_request_before_callbacks` runs for each matched handler right
 * before its permission callback, with the request's URL parameters set
 * from the route.
 *
 * @see DispatchedRestRouteProvider
 * @implements CanHandle<Ready>
 */
class RememberDispatchedRestRoute implements CanHandle
{
    protected DispatchedRestRouteProvider $route;

    public function __construct(DispatchedRestRouteProvider $route)
    {
        $this->route = $route;
    }

    public function handle(Event $event): void
    {
        add_filter('rest_request_before_callbacks', [$this, 'rememberRequest'], 10, 3);
    }

    /**
     * Filter callback. Records the request's route and passes the response through untouched.
     *
     * @param mixed $response
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public function rememberRequest($response, $handler, $request)
    {
        if ($request instanceof WP_REST_Request) {
            $this->route->remember($request);
        }

        return $response;
    }
}
