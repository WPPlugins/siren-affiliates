<?php

namespace Siren\Programs\Rest\Service;

use Siren\Validations\Core\IsStoredAmount;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Service\Rest\Services\ValidatesProgramFields;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Core\Service\Interceptors\OnSuccess;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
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
use Siren\Vendor\PHPNomad\Rest\Validations\KeysAreAny;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Programs\Rest\Service\Services\ProgramFromRequestService;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Events\EngagementTypeValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Programs\Rest\Service\Services\ChosenPostConversionActions;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

class CreateNewProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors, RunsInUnitOfWork
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ValidatesProgramFields;

    protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware;
    protected ChosenPostConversionActions $chosenActions;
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

    protected ReferencedRecordsMiddlewareFactory $references;
    protected CollaboratorDatastore $collaborators;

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
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        CollaboratorDatastore $collaborators,
        RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        ChosenPostConversionActions $chosenActions
    )
    {
        $this->chosenActions = $chosenActions;
        $this->capabilityMiddleware = $capabilityMiddleware;
        $this->references = $references;
        $this->collaborators = $collaborators;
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
        $event = new IncentiveValidationsInitiated($incentiveType, ActionTypes::Create);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getIncentiveResolverValidations(string $incentiveResolverType): array
    {
        $event = new IncentiveResolverValidationsInitiated($incentiveResolverType, ActionTypes::Create);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @return ValidationSet[]
     */
    protected function getEngagementTypeResolverValidations(array $engagementTypes): array
    {
        $event = new EngagementTypeValidationsInitiated($engagementTypes, ActionTypes::Create);
        $this->event->broadcast($event);

        return $event->getValidations();
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        // A new program pays in the currency the request names.
        $payoutLimit = fn(int $minimum) => (new IsStoredAmount(
            $this->currencyProviderService,
            fn(Request $request) => self::textOrEmpty($request->getParam('units')),
            $minimum
        ))->nullable();

        return array_merge($this->programFieldValidations(true, fn() => $this->engagementStrategyProviderService->getKeys(), $payoutLimit), [
            'incentiveType' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf($this->incentiveStorageService->getKeys())),
            'incentiveResolverType' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf($this->incentiveResolverStorageService->getKeys())),
            'units' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf($this->currencyProviderService->getCurrencyIdentifiers())),
            //TODO: UPDATE THIS VALIDATION TO CHECK FROM A REGISTRY OF STATUSES.
            'status' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf(['active', 'inactive'])),
        ]);
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->programFromRequestService->getProgramAttributes($request);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase();
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            // Customer filters belong to Plus. Saving a program stays open to
            // every plan, so the gate applies only when the request sets them.
            ...$this->capabilityMiddleware->whenFieldFilled($request, 'engagementFilters', Capabilities::CustomerSuppressionFilters),
            // An action from a higher plan, such as binding the winning
            // collaborator to the customer for life, is refused when this
            // save turns it on. One the program already runs is not, so a
            // program that moved down a plan can still be saved.
            $this->capabilityMiddleware->forChoices(fn(Request $request): array => $this->chosenActions->newlyChosen($request, null)),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Program::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject(Program::class, [
                'collaboratorIds' => $this->collaborators,
            ]),
            new ValidationMiddleware($this->getIncentiveValidations(self::textOrEmpty($request->getParam('incentiveType')))),
            new ValidationMiddleware($this->getIncentiveResolverValidations(self::textOrEmpty($request->getParam('incentiveResolverType')))),
            new ValidationMiddleware($this->getEngagementTypeResolverValidations(is_array($request->getParam('engagementTypes')) ? $request->getParam('engagementTypes') : []))
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            // Listeners of the action event write the record's related rows, so it
            // is only broadcast when the record itself was saved.
            new OnSuccess(new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Create, $request, $response), $this->event)), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}