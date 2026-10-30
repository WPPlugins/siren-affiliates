<?php

namespace Siren\Opportunities\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Adapters\OpportunityAdapter;
use Siren\Opportunities\Core\Models\Builder\OpportunityBuilder;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Opportunities\Service\Providers\OpportunitiesServiceConfigurationProvider;
use Siren\Opportunities\Service\Rest\Events\OpportunityActionEvent;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * PUT endpoint for updating a single opportunity.
 *
 * Endpoint: PUT /opportunities/{id}
 *
 * Accepts a partial attribute body and broadcasts {@see OpportunityActionEvent} via
 * {@see EventInterceptor} so extension tiers can intercept writes for additional fields
 * (e.g. Plus contributes `customerCollaborators` through
 * {@see \Siren\Plus\Core\Opportunities\Handlers\Interceptors\SaveCustomerCollaboratorsOnOpportunity}).
 */
class UpdateOpportunity implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use UpdateController;
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    /** The Plus field that rewrites an opportunity's lifetime links. */
    private const CUSTOMER_COLLABORATORS_FIELD = 'customerCollaborators';

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware;

    public function __construct(
        Response                                  $response,
        OpportunitiesServiceConfigurationProvider $config,
        OpportunityDatastore                      $datastore,
        OpportunityAdapter                        $adapter,
        LoggerStrategy                            $logger,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ResponseNormalizerInterceptor             $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor          $opportunityIdResponseInterceptor,
        RequiresCapabilityMiddlewareFactory       $capabilityMiddleware
    ) {
        $this->capabilityMiddleware = $capabilityMiddleware;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    public function getValidations(): array
    {
        // status enum is intentionally narrower than the datastore accepts: rows can hold
        // `active|inactive|invalid` but `invalid` is owned by OpportunityInvalidationService
        // and must not be operator-settable. Promotion across the active/inactive line is the
        // only operator action this endpoint admits.
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'status' => (new ValidationSet())->addValidation(fn() => new IsAny(['active', 'inactive'])),
            // lastTriggered is expected as an ISO-8601 string; the datastore layer parses it
            // through DateFormatterService. A stricter regex/format check would need a
            // PHPNomad validator that doesn't exist yet — tracked for follow-up.
            'lastTriggered' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return (new OpportunityBuilder())
            ->setStatus($request->getParam('status'))
            ->setLastTriggered($request->getParam('lastTriggered'))
            ->build();
    }

    /**
     * Override UpdateController::getResponse so the response body returns the updated record
     * (the trait only sets status 200, which causes frontend JSON parse errors). Mirrors
     * {@see \Siren\Programs\Rest\Service\UpdateProgram::getResponse}.
     *
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        try {
            $attributes = $this->buildAttributes($request);

            if (!empty($attributes)) {
                $this->datastore->update($request->getParam('id'), $attributes);
            }

            $record = $this->datastore->find($request->getParam('id'));
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            // Lifetime links belong to Plus. Saving an opportunity stays open
            // to every plan, so the gate applies only when the request sends
            // the customerCollaborators list, even an empty one, because that
            // list rewrites the links. Nothing else sends it, so an ordinary
            // save never trips the gate. A value that is not a list is ignored
            // by the save and passes. The gate reads the plan in force, which
            // is also the build's tier on WordPress.
            ...$this->customerLinkingGate($request),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Opportunity::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * @return array<int, \Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware>
     */
    protected function customerLinkingGate(Request $request): array
    {
        if (!is_array($request->getParam(self::CUSTOMER_COLLABORATORS_FIELD))) {
            return [];
        }

        return [$this->capabilityMiddleware->forOrganization(Capabilities::CustomerLinking)];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new OpportunityActionEvent(ActionTypes::Update, $request, $response), $this->event),
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
