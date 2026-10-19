<?php

namespace Siren\WordPress\Core\Providers;

use WP_REST_Request;

/**
 * The URL parameters of the REST route WordPress is dispatching, such as
 * `eventSlug` for `/siren/v1/event/{eventSlug}`.
 *
 * WP_REST_Request::get_param() merges body and query parameters over the
 * route's, so a body `eventSlug` would replace the one in the URL. The URL
 * parameters held here come from the route WordPress matched and nothing
 * else. {@see \Siren\WordPress\Core\Listeners\RememberDispatchedRestRoute}
 * records them on `rest_request_before_callbacks`, which WordPress fires for
 * each handler right before its permission callback.
 *
 * The container shares one instance, so the listener that records the route
 * and the middleware that reads it see the same values.
 */
class DispatchedRestRouteProvider
{
    /** @var array<string, mixed> */
    protected array $urlParams = [];

    public function remember(WP_REST_Request $request): void
    {
        $this->urlParams = $request->get_url_params();
    }

    /**
     * @return string|null The URL parameter, or null when the dispatched route has none by that name.
     */
    public function getUrlParam(string $name): ?string
    {
        $value = $this->urlParams[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
