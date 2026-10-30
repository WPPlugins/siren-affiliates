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
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Configs\Database\Service\Datastores\Config\ConfigsTable;
use Siren\Validations\Core\IsText;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Inbound\Core\Interfaces\StorefrontTrackerLinks;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Service\Formatters\InboundConnectionFormatter;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\StorefrontAttributionWindow;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * PUT /inbound/{sourceSlug} — configures (or rotates) an inbound source connection.
 *
 * Body: { signingSecret, mode? }
 *
 * `mode: "test"` configures the separate test-mode connection, which has its
 * own URL and secret, for sources that support it. Without it, the live
 * connection is configured.
 *
 * On first configure the endpoint token is generated server-side and the
 * resulting webhook URL is returned for the customer to paste into the
 * external platform's dashboard. Subsequent calls replace the signing secret
 * while keeping the token — and therefore the URL — stable.
 */
class ConfigureInboundConnection implements Controller, HasMiddleware, HasValidations, HasInterceptors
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

        $signingSecret = trim((string) $request->getParam('signingSecret'));

        if ($signingSecret === '') {
            throw new RestException('A signing secret is required.', [], 400);
        }

        try {
            $connection = $mode === InboundMode::LIVE
                ? $this->connections->configure($slug, $signingSecret)
                : $this->connections->configure($slug, $signingSecret, $mode);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to save the inbound connection.', [], 500);
        }

        $status = $this->formatter->toStatusArray($slug, $connection, $this->sourceSupportsTestMode($strategy), $mode);

        try {
            $status = $this->describeStorefront($status, $slug, $strategy, $mode);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to save the inbound connection.', [], 500);
        }

        return $this->response
            ->setJson($status)
            ->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Put;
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, InboundConnection::class),
            new ValidationMiddleware($this),
        ];
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return [
            // A secret longer than the settings column cannot be stored.
            'signingSecret' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(ConfigsTable::VALUE_LENGTH)),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
