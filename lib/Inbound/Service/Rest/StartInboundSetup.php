<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Interfaces\StorefrontTrackerLinks;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Formatters\InboundConnectionFormatter;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST /inbound/{sourceSlug} — starts setting up an inbound source.
 *
 * Body: { mode? }
 *
 * Makes the connection, waiting for its signing secret, and its webhook URL,
 * which the merchant pastes into the external platform before the platform
 * reveals a secret. A source that records storefront visits gets its
 * storefront key too, so the snippet the merchant copies already works.
 * Starting again changes nothing that exists and mints only what is missing.
 *
 * `mode: "test"` starts the separate test-mode connection, for sources that
 * support it. Answers the same status as {@see GetInboundConnection}.
 */
class StartInboundSetup implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesInboundMode;
    use ResolvesInboundProperty;
    use DescribesStorefront;

    protected Response $response;
    protected InboundSourceProviderService $sources;
    protected InboundConnectionService $connections;
    protected InboundConnectionFormatter $formatter;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    /** How many days the storefront script keeps a visit token. The container always supplies it. */
    protected ?StorefrontAttributionWindow $attributionWindow;

    /** The hosted tracker's one-line install. Null where the platform serves none. */
    protected ?StorefrontTrackerLinks $trackerLinks;

    public function __construct(
        Response                         $response,
        InboundSourceProviderService     $sources,
        InboundConnectionService         $connections,
        InboundConnectionFormatter       $formatter,
        AuthPolicyEvaluatorService       $authPolicyEvaluatorService,
        CurrentContextResolverStrategy   $currentContextResolverStrategy,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ?StorefrontAttributionWindow     $attributionWindow = null,
        ?StorefrontTrackerLinks          $trackerLinks = null,
        protected ?InboundPropertyContext $propertyContext = null,
        protected ?InboundPropertyResolver $propertyResolver = null
    ) {
        $this->attributionWindow = $attributionWindow;
        $this->trackerLinks = $trackerLinks;
        $this->response = $response;
        $this->sources = $sources;
        $this->connections = $connections;
        $this->formatter = $formatter;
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
            $connection = $this->connections->getOrCreateConnection($slug, $mode);
            $status = $this->formatter->toStatusArray($slug, $connection, $this->sourceSupportsTestMode($strategy), $mode);
            $status = $this->describeStorefront($status, $slug, $strategy, $mode);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to start setting up the inbound connection.', [], 500);
        }

        return $this->response
            ->setJson($status)
            ->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Post;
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, InboundConnection::class),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
