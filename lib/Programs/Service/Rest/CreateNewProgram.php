<?php

namespace Siren\Programs\Service\Rest;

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

class CreateNewProgram implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use CreateController;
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
        $requiredString = (new ValidationSet())->setRequired()
            ->addValidation(fn() => new IsType(BasicTypes::String));

        return [
            'name' => $requiredString,
            'description' => $requiredString,
            'incentiveType' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny($this->incentiveStorageService->getKeys())),
            'incentiveResolverType' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny($this->incentiveResolverStorageService->getKeys())),
            'units' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny($this->currencyProviderService->getCurrencyIdentifiers())),
            //TODO: UPDATE THIS VALIDATION TO CHECK FROM A REGISTRY OF STATUSES.
            'status' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny(['active', 'inactive'])),
            'engagementTypes' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new KeysAreAny($this->engagementStrategyProviderService->getKeys()))
        ];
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Program::class),
            new ValidationMiddleware($this),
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
            new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Create, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}