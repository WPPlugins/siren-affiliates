<?php

namespace Siren\Inbound\Service\Rest;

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
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * DELETE /inbound/{sourceSlug} — disables an inbound source connection.
 *
 * Deletes both the signing secret and the endpoint token, so the org's
 * webhook URL immediately stops resolving. Re-configuring later issues a
 * fresh token (and therefore a new URL).
 *
 * Query: ?mode=test disables only the test-mode connection. Without it, only
 * the live connection is disabled. Each leaves the other mode alone.
 */
class DisableInboundConnection implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesInboundMode;
    use ResolvesInboundProperty;

    protected Response $response;
    protected InboundSourceProviderService $sources;
    protected InboundConnectionService $connections;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                         $response,
        InboundSourceProviderService     $sources,
        InboundConnectionService         $connections,
        AuthPolicyEvaluatorService       $authPolicyEvaluatorService,
        CurrentContextResolverStrategy   $currentContextResolverStrategy,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        protected ?InboundPropertyContext $propertyContext = null,
        protected ?InboundPropertyResolver $propertyResolver = null
    ) {
        $this->response = $response;
        $this->sources = $sources;
        $this->connections = $connections;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        $strategy = $this->sources->get($slug);

        if (!$strategy) {
            return $this->response->setError('Unknown inbound source.', 404);
        }

        $mode = $this->resolveMode($request, $strategy);
        $this->useRequestedProperty($request);

        try {
            if ($mode === InboundMode::LIVE) {
                $this->connections->disable($slug);
            } else {
                $this->connections->disable($slug, $mode);
            }
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        }

        return $this->response->setJson(['success' => true])->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Delete;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/inbound/{sourceSlug}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, InboundConnection::class),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
