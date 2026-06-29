<?php

namespace Siren\Distributions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Distributions\Service\Providers\DistributorsServiceConfigurationProvider;
use Siren\Metrics\Core\Models\Metric;
use Siren\Metrics\Core\Services\ManualMetricAttributionService;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for manually crediting a metric to a collaborator.
 *
 * Triggers manual metric attribution for a specified collaborator. This creates
 * or updates metrics for all active distributors with 'manual' metric type
 * configured for the collaborator.
 *
 * Endpoint: POST /distributors/credit-metric
 *
 * Request body:
 * - collaboratorId: int - The collaborator to credit
 *
 * Example:
 * POST /distributors/credit-metric
 * {
 *   "collaboratorId": 42
 * }
 *
 * Response:
 * {
 *   "success": true
 * }
 *
 * @see \Siren\Metrics\Core\Services\ManualMetricAttributionService::attributeMetric
 */
class CreditMetric implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected DistributorsServiceConfigurationProvider $config;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ManualMetricAttributionService $manualMetricAttributionService;
    protected LoggerStrategy $logger;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    /**
     * @param Response $response The HTTP response object.
     * @param DistributorsServiceConfigurationProvider $config Configuration provider for endpoint base.
     * @param CollaboratorDatastore $collaboratorDatastore Datastore for collaborator lookup.
     * @param ManualMetricAttributionService $manualMetricAttributionService Service to trigger manual metric attribution.
     * @param LoggerStrategy $logger Logger for error handling.
     * @param AuthPolicyEvaluatorService $authPolicyEvaluatorService Auth policy evaluator.
     * @param CurrentContextResolverStrategy $currentContextResolver Current context resolver for auth.
     * @param CollaboratorAliasesDatastore $aliasDatastore Datastore for collaborator alias lookups.
     */
    public function __construct(
        Response                                 $response,
        DistributorsServiceConfigurationProvider $config,
        CollaboratorDatastore                    $collaboratorDatastore,
        ManualMetricAttributionService           $manualMetricAttributionService,
        LoggerStrategy                           $logger,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolver,
        CollaboratorAliasesDatastore             $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->manualMetricAttributionService = $manualMetricAttributionService;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
        $this->aliasDatastore = $aliasDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Credits a metric to the specified collaborator.
     *
     * @param Request $request The HTTP request containing collaboratorId.
     * @return Response Response with success status or error.
     */
    public function getResponse(Request $request): Response
    {
        $collaboratorId = (int) $request->getParam('collaboratorId');

        try {
            $collaborator = $this->collaboratorDatastore->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('Collaborator not found.', 404);
            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Error fetching collaborator.', 500);
            return $this->response;
        }

        $this->manualMetricAttributionService->attributeMetric($collaborator);

        $this->response->setJson(['success' => true])->setStatus(200);

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/credit-metric';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Metric::class),
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the CreditMetric endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name.
     */
    public function getValidations(): array
    {
        return [
            'collaboratorId' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
