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
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Service\Formatters\InboundTestDeliveryFormatter;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\InboundTestModeService;

/**
 * GET /inbound/{sourceSlug}/test-deliveries — lists recent test-mode deliveries.
 *
 * Newest first. Each row says what the delivery would have done on the live
 * connection and who its tracking id would have credited. None of them is a
 * sale, and none is counted anywhere else.
 *
 * @see \Siren\Inbound\Service\Services\InboundTestModeService
 */
class ListInboundTestDeliveries implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesInboundMode;
    use ResolvesInboundProperty;

    protected Response $response;
    protected InboundSourceProviderService $sources;
    protected InboundTestModeService $testMode;
    protected InboundTestDeliveryFormatter $formatter;
    protected CurrentContextResolverStrategy $currentContextResolver;

    public function __construct(
        Response                       $response,
        InboundSourceProviderService   $sources,
        InboundTestModeService         $testMode,
        InboundTestDeliveryFormatter      $formatter,
        AuthPolicyEvaluatorService     $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected ?InboundPropertyContext $propertyContext = null,
        protected ?InboundPropertyResolver $propertyResolver = null
    ) {
        $this->response = $response;
        $this->sources = $sources;
        $this->testMode = $testMode;
        $this->formatter = $formatter;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        $strategy = $this->sources->get($slug);

        if (!$strategy || !$this->sourceSupportsTestMode($strategy)) {
            return $this->response->setError('Test mode is not available for this source.', 404);
        }

        $this->useRequestedOrOnlyProperty($request, $slug);

        try {
            $events = $this->testMode->recent($slug);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load test events.', [], 500);
        }

        return $this->response
            ->setJson(array_map([$this->formatter, 'toArray'], $events))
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
        return '/inbound/{sourceSlug}/test-deliveries';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, InboundConnection::class),
        ];
    }
}
