<?php

namespace Siren\Distributions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolverStorageService;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Distributions\Core\Models\Adapters\DistributorAdapter;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Service\Providers\DistributorsServiceConfigurationProvider;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for creating a new distributor.
 *
 * Endpoint: POST /distributors
 *
 * Request body:
 * - name: string (required) - Distributor name
 * - description: string (required) - Distributor description
 * - distributionResolver: string (required) - Class name of the distribution incentive resolver
 * - distributionPoolResolver: string (required) - Class name of the distribution pool resolver
 * - status: string (required) - Status ('active' or 'inactive')
 * - units: string (required) - Currency/unit identifier
 * - schedule: array (optional) - DateTime modifier strings for distribution schedule
 *
 * Example:
 * POST /distributors
 * {
 *   "name": "Monthly Distribution",
 *   "description": "Monthly distribution of earnings",
 *   "distributionResolver": "percentage_based",
 *   "distributionPoolResolver": "standard_pool",
 *   "status": "active",
 *   "units": "USD",
 *   "schedule": ["first day of next month"]
 * }
 */
class CreateNewDistributor implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected DistributorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected DistributionIncentiveResolverStorageService $resolverStorageService;
    protected CurrencyProviderService $currencyProviderService;
    protected DistributorScheduleStorageService $scheduleStorage;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                     $response,
        DistributorsServiceConfigurationProvider     $config,
        DistributorDatastore                         $datastore,
        DistributorAdapter                           $adapter,
        LoggerStrategy                               $logger,
        DistributionIncentiveResolverStorageService  $resolverStorageService,
        CurrencyProviderService                      $currencyProviderService,
        DistributorScheduleStorageService            $scheduleStorage,
        EventStrategy                                $event,
        AuthPolicyEvaluatorService                   $authPolicyEvaluatorService,
        CurrentContextResolverStrategy               $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->resolverStorageService = $resolverStorageService;
        $this->currencyProviderService = $currencyProviderService;
        $this->scheduleStorage = $scheduleStorage;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        $requiredString = (new ValidationSet())->setRequired()
            ->addValidation(fn() => new IsType(BasicTypes::String));

        return [
            'name' => $requiredString,
            'description' => $requiredString,
            'distributionResolver' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny($this->resolverStorageService->getKeys())),
            'distributionPoolResolver' => $requiredString,
            'units' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny($this->currencyProviderService->getCurrencyIdentifiers())),
            'status' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['active', 'inactive'])),
            'schedule' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * Creates a new distributor and saves schedule configuration.
     *
     * @param Request $request The HTTP request
     * @return Response
     */
    public function getResponse(Request $request): Response
    {
        try {
            $record = $this->datastore->create($this->buildAttributes($request));

            // Save schedule if provided
            $schedule = $request->getParam('schedule');
            if ($schedule && is_array($schedule)) {
                $this->scheduleStorage->setSchedule($record->getId(), $schedule);
            }

            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(201);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /**
     * Builds distributor attributes from the request.
     *
     * @param Request $request The HTTP request
     * @return array The attributes for creating the distributor
     */
    protected function buildAttributes(Request $request): array
    {
        return [
            'name' => $request->getParam('name'),
            'description' => $request->getParam('description'),
            'distributionResolver' => $request->getParam('distributionResolver'),
            'distributionPoolResolver' => $request->getParam('distributionPoolResolver'),
            'status' => $request->getParam('status'),
            'units' => $request->getParam('units'),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Distributor::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new DistributorActionEvent(ActionTypes::Create, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
