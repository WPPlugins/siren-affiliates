<?php

namespace Siren\Distributions\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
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
 * PUT endpoint for updating an existing distributor.
 *
 * Endpoint: PUT /distributors/{id}
 *
 * Request body (all fields optional except id):
 * - id: int (required) - Distributor ID
 * - name: string - Distributor name
 * - description: string - Distributor description
 * - distributionResolver: string - Class name of the distribution incentive resolver
 * - distributionPoolResolver: string - Class name of the distribution pool resolver
 * - status: string - Status ('active' or 'inactive')
 * - units: string - Currency/unit identifier
 * - schedule: array - DateTime modifier strings for distribution schedule
 *
 * Example:
 * PUT /distributors/1
 * {
 *   "id": 1,
 *   "name": "Updated Distribution Name",
 *   "status": "inactive",
 *   "schedule": ["first day of next month", "+14 days"]
 * }
 */
class UpdateDistributor implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use UpdateController;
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
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'name' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'description' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'distributionResolver' => (new ValidationSet())
                ->addValidation(fn() => new IsAny($this->resolverStorageService->getKeys())),
            'distributionPoolResolver' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'units' => (new ValidationSet())
                ->addValidation(fn() => new IsAny($this->currencyProviderService->getCurrencyIdentifiers())),
            'status' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['active', 'inactive'])),
            'schedule' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * Updates a distributor and saves schedule configuration.
     *
     * Override UpdateController::getResponse to return the updated record in the response body.
     * The base trait only sets status 200 without a body, which causes frontend JSON parse errors.
     *
     * @param Request $request The HTTP request
     * @return Response
     */
    public function getResponse(Request $request): Response
    {
        try {
            $id = (int) $request->getParam('id');
            $attributes = $this->buildAttributes($request);

            if (!empty($attributes)) {
                $this->datastore->update($id, $attributes);
            }

            // Save schedule if provided
            $schedule = $request->getParam('schedule');
            if ($schedule !== null && is_array($schedule)) {
                $this->scheduleStorage->setSchedule($id, $schedule);
            }

            // Fetch and return the updated record
            $record = $this->datastore->find($id);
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

    /**
     * Builds distributor attributes from the request for update.
     *
     * @param Request $request The HTTP request
     * @return array The attributes for updating the distributor
     */
    protected function buildAttributes(Request $request): array
    {
        $attributes = [];

        $fields = ['name', 'description', 'distributionResolver', 'distributionPoolResolver', 'status', 'units'];

        foreach ($fields as $field) {
            $value = $request->getParam($field);
            if ($value !== null) {
                $attributes[$field] = $value;
            }
        }

        return $attributes;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Distributor::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new DistributorActionEvent(ActionTypes::Update, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
