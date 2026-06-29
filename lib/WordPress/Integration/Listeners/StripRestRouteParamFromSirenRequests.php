<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use WP_REST_Request;

/**
 * Strips the `rest_route` query param WordPress injects when routing
 * plain-permalink REST requests (?rest_route=/siren/v1/...) so downstream
 * middleware never sees it.
 *
 * WP_REST_Request merges that param into the request bag alongside the
 * JSON body. Schema validators with `additionalProperties:false` at the
 * top level reject it as an unknown property, and the failure message
 * — "additional properties not allowed" for a key no caller supplied —
 * is confusing. Handling the cleanup here keeps Service-tier code free
 * of platform-specific knowledge about WordPress URL routing.
 */
class StripRestRouteParamFromSirenRequests implements CanHandle
{
    protected HasRestNamespace $restNamespaceProvider;

    public function __construct(HasRestNamespace $restNamespaceProvider)
    {
        $this->restNamespaceProvider = $restNamespaceProvider;
    }

    public function handle(Event $event): void
    {
        $namespace = $this->restNamespaceProvider->getRestNamespace();

        add_filter(
            'rest_pre_dispatch',
            function ($result, $server, WP_REST_Request $request) use ($namespace) {
                if (str_starts_with($request->get_route(), '/' . $namespace . '/')) {
                    $request->offsetUnset('rest_route');
                }
                return $result;
            },
            10,
            3
        );
    }
}
