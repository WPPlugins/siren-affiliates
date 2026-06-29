<?php

namespace Siren\Programs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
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
use Siren\Vendor\PHPNomad\Rest\Validations\KeysAreAny;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Programs\Service\Rest\Services\ProgramFromRequestService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Events\EngagementTypeValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class UpdateProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    //TODO: REFACTOR THIS AND CREATENEWPROGRAM SO THE CODE IS NOT REPEATED.
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected HasSession $currentSessionProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected IncentiveStorageService $incentiveStorageService;
    protected IncentiveResolverStorageService $incentiveResolverStorageService;
    protected CurrencyProviderService $currencyProviderService;
    protected ProgramFromRequestService $programFromRequestService;
    protected EngagementTriggerStrategyProviderService $engagementStrategyProviderService;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        ProgramsServiceConfigurationProvider     $config,
        ProgramDatastore                         $programDatastore,
        ProgramAdapter                           $adapter,
        LoggerStrategy                           $logger,
        IncentiveStorageService                  $incentiveStorageService,
        IncentiveResolverStorageService          $incentiveResolverStorageService,
        CurrencyProviderService                  $currencyProviderService,
        ProgramFromRequestService                $programFromRequestService,
        EngagementTriggerStrategyProviderService $engagementStrategyProviderService,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    )
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->programFromRequestService = $programFromRequestService;
        $this->incentiveStorageService = $incentiveStorageService;
        $this->incentiveResolverStorageService = $incentiveResolverStorageService;
        $this->engagementStrategyProviderService = $engagementStrategyProviderService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $programDatastore;
        $this->adapter = $adapter;
        $this->currencyProviderService = $currencyProviderService;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveValidations(string $incentiveType): array
    {
        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverValidations(string $incentiveResolverType): array
    {
        $event = new IncentiveResolverValidationsInitiated($incentiveResolverType, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getEngagementTypeResolverValidations(array $engagementTypes): array
    {
        $event = new EngagementTypeValidationsInitiated($engagementTypes, ActionTypes::Update);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'name' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String)),
            'description' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String)),
            'incentiveType' => (new ValidationSet())->addValidation(fn() => new IsAny($this->incentiveStorageService->getKeys())),
            'incentiveResolverType' => (new ValidationSet())->addValidation(fn() => new IsAny($this->incentiveResolverStorageService->getKeys())),
            'units' => (new ValidationSet())->addValidation(fn() => new IsAny($this->currencyProviderService->getCurrencyIdentifiers())),
            //TODO: UPDATE THIS VALIDATION TO CHECK FROM A REGISTRY OF STATUSES.
            'status' => (new ValidationSet())->addValidation(fn() => new IsAny(['active', 'inactive', 'draft', 'deleted'])),
            'engagementTypes' => (new ValidationSet())
                ->addValidation(fn() => new KeysAreAny($this->engagementStrategyProviderService->getKeys()))
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->programFromRequestService->getProgramAttributes($request);
    }

    /**
     * Override UpdateController::getResponse to return the updated record in the response body.
     * The base trait only sets status 200 without a body, which causes frontend JSON parse errors.
     *
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        try {
            $attributes = $this->buildAttributes($request);

            // Updating a record when there's nothing to update throws an exception.
            // This ensures that the request continues even if nothing updates.
            if (!empty($attributes)) {
                $this->datastore->update($request->getParam('id'), $this->buildAttributes($request));
            }

            // Fetch and return the updated record
            $record = $this->datastore->find($request->getParam('id'));
            $this->response
                ->setJson($this->adapter->toArray($record))
                ->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response
                ->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response
                ->setError('Something went wrong when trying to complete the request.', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Program::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new ValidationMiddleware($this->getIncentiveValidations($request->getParam('incentiveType') ?? '')),
            new ValidationMiddleware($this->getIncentiveResolverValidations($request->getParam('incentiveResolverType') ?? '')),
            new ValidationMiddleware($this->getEngagementTypeResolverValidations($request->getParam('engagementTypes') ?? []))
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Update, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}