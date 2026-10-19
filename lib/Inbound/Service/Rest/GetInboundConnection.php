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
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Service\Formatters\InboundConnectionFormatter;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET /inbound/{sourceSlug} — gets the org's connection status for an inbound source.
 *
 * Returns whether the source is configured, the org's webhook URL (to paste
 * into the external platform's dashboard), and a masked preview of the
 * stored signing secret. The raw secret is never returned.
 *
 * The endpoint token is minted on first access so the webhook URL exists
 * before the signing secret: platforms like Stripe only reveal a secret
 * after the URL has been registered with them.
 *
 * Query: ?mode=test reads the separate test-mode connection, for sources
 * that support it. Without it, the live connection is read.
 */
class GetInboundConnection implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesInboundMode;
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

    public function __construct(
        Response                         $response,
        InboundSourceProviderService     $sources,
        InboundConnectionService         $connections,
        InboundConnectionFormatter       $formatter,
        AuthPolicyEvaluatorService       $authPolicyEvaluatorService,
        CurrentContextResolverStrategy   $currentContextResolverStrategy,
        ResponseNormalizerInterceptor    $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ?StorefrontAttributionWindow     $attributionWindow = null
    ) {
        $this->attributionWindow = $attributionWindow;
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

        try {
            $connection = $mode === InboundMode::LIVE
                ? $this->connections->getOrCreateConnection($slug)
                : $this->connections->getOrCreateConnection($slug, $mode);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the inbound connection.', [], 500);
        }

        $status = $this->formatter->toStatusArray($slug, $connection, $this->sourceSupportsTestMode($strategy), $mode);

        try {
            $status = $this->describeStorefront($status, $slug, $strategy, $mode);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the inbound connection.', [], 500);
        }

        return $this->response
            ->setJson($status)
            ->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, InboundConnection::class),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
