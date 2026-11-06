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
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Service\Services\InboundDeliveryReceiptService;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;

/**
 * GET /inbound/{sourceSlug} — gets the org's connection status for an inbound source.
 *
 * Returns whether the source is configured, whether setup has started, the
 * org's webhook URL (to paste into the external platform's dashboard), and a
 * masked preview of the stored signing secret. The raw secret is never
 * returned.
 *
 * Reading changes nothing. The webhook URL exists once the merchant starts
 * setup ({@see StartInboundSetup}), so until then it is null. A merchant who
 * only opens a setup screen leaves no connection behind.
 *
 * A source that reports its deliveries also gets `deliveries`: each event
 * type it reads, whether it is required, and when it was first and last
 * verified, plus the last refused delivery
 * ({@see InboundDeliveryReceiptService::describe()}). A source whose stores
 * have their own addresses gets `store`: the address saved on the Property
 * and the store's handle, when known.
 *
 * Query: ?mode=test reads the separate test-mode connection, for sources
 * that support it. Without it, the live connection is read.
 */
class GetInboundConnection implements Controller, HasMiddleware, HasInterceptors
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
        protected ?InboundPropertyResolver $propertyResolver = null,
        protected ?InboundDeliveryReceiptService $receipts = null,
        protected ?PropertyDatastore $properties = null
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
            $connection = $this->connections->viewConnection($slug, $mode);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the inbound connection.', [], 500);
        }

        $status = $this->formatter->toStatusArray($slug, $connection, $this->sourceSupportsTestMode($strategy), $mode);

        try {
            $status = $connection === null ? $status : $this->describeStorefront($status, $slug, $strategy, $mode, false);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the inbound connection.', [], 500);
        }

        if ($connection !== null && $strategy instanceof ReportsDeliveries) {
            $status = $this->describeDeliveries($status, $connection, $strategy);
        }

        return $this->response
            ->setJson($status)
            ->setStatus(200);
    }

    /**
     * Adds what reached the connection, and for a source whose stores have
     * their own addresses, the store's address and handle.
     *
     * The handle comes from the saved address when it is on the platform's
     * own domain, else from the store the first verified delivery named.
     *
     * @param array<string, mixed> $status
     * @return array<string, mixed>
     */
    protected function describeDeliveries(array $status, InboundConnection $connection, ReportsDeliveries $strategy): array
    {
        $deliveries = null;

        if ($this->receipts !== null) {
            $deliveries = $this->receipts->describe($connection, $strategy);
            $status['deliveries'] = $deliveries;
        }

        $identity = $strategy->storeIdentity();

        if ($identity === null) {
            return $status;
        }

        $address = null;
        $propertyId = $connection->getPropertyId();

        if ($this->properties !== null && $propertyId !== null) {
            try {
                $property = $this->properties->find($propertyId);
                $address = $property instanceof Property && trim($property->getSiteUrl()) !== '' ? trim($property->getSiteUrl()) : null;
            } catch (RecordNotFoundException | DatastoreErrorException) {
                $address = null;
            }
        }

        $host = $address === null ? '' : (string) parse_url($address, PHP_URL_HOST);
        $sender = is_array($deliveries) ? $deliveries['sender'] : null;

        $status['store'] = [
            'address' => $address,
            'handle' => $identity->handleFromHost($host) ?? ($sender === null ? null : $identity->handleFromHost($sender)),
        ];

        return $status;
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
