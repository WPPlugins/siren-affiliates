<?php

namespace Siren\OAuth\Service\Middleware;

use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore;
use Siren\OAuth\Core\Services\ClientRevocationService;
use Siren\OAuth\Core\Services\OAuthJwtService;
use Siren\OAuth\Core\Services\ScopeService;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Builds per-endpoint guards for OAuth-only surfaces (migration import,
 * and whatever connected sites are granted next). Factory-shaped like
 * RateLimitMiddlewareFactory: the endpoint names the scope it demands,
 * the factory carries the shared services.
 */
class OAuthScopeMiddlewareFactory
{
    public function __construct(
        protected OAuthJwtService $jwt,
        protected ScopeService $scopes,
        protected TenantContextProvider $tenantContext,
        protected ?OAuthClientDatastore $clients = null,
        protected ?ClientRevocationService $revocations = null,
    ) {
    }

    public function requiring(string $scope): OAuthScopeMiddleware
    {
        return new OAuthScopeMiddleware($this->jwt, $this->scopes, $this->tenantContext, $scope, $this->clients, $this->revocations);
    }
}
