<?php

namespace Siren\Reporting\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Reporting\Service\Services\ConnectionHealthService;

/**
 * GET /connection-health: each of the organization's connections, when it
 * last had activity, and what its last check found, for the integration
 * screens.
 *
 * Only a connection idle for more than a day has a check, and a check that
 * could not tell is not shown. A member kept to some stores reads only
 * their records.
 */
class GetConnectionHealth implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected ConnectionHealthService $health,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService
    ) {
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    public function getResponse(Request $request): Response
    {
        return $this->response->setJson(['connections' => $this->health->overview()])->setStatus(200);
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return '/connection-health';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, InboundConnection::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
