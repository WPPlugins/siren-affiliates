<?php

namespace Siren\Collaborators\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\HasSession;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Traits\CreateController;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Framework\Validations\IsUniqueDatabaseValue;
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
use Siren\Vendor\PHPNomad\Rest\Validations\IsEmail;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Interfaces\CollaboratorStatusProvider;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Service\Rest\Middleware\MutateCreateCollaboratorArguments;
use Siren\Collaborators\Service\Rest\Services\CollaboratorFromRequestService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class CreateNewCollaborator implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use CreateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected CollaboratorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected MutateCreateCollaboratorArguments $mutateCreateCollaboratorArguments;
    protected HasSession $currentSessionProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorFromRequestService $collaboratorFromRequestService;
    protected EventStrategy $event;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorStatusProvider $statusProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $collaboratorDatastore,
        CollaboratorAdapter                       $adapter,
        LoggerStrategy                            $logger,
        MutateCreateCollaboratorArguments         $mutateCreateCollaboratorArguments,
        CollaboratorFromRequestService            $collaboratorFromRequestService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        EventStrategy                             $eventStrategy,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        ProgramDatastore                          $programDatastore,
        CollaboratorStatusProvider                $statusProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    )
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->programDatastore = $programDatastore;
        $this->statusProvider = $statusProvider;
        $this->event = $eventStrategy;
        $this->collaboratorFromRequestService = $collaboratorFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $collaboratorDatastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->mutateCreateCollaboratorArguments = $mutateCreateCollaboratorArguments;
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
            'fullName' => $requiredString,
            'nickname' => $requiredString,
            'programs' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array))
                ->addValidation(fn() => new IdsExist($this->programDatastore, $this->logger)),
            'email' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsEmail())
                ->addValidation(fn() => new IsUniqueDatabaseValue($this->datastore)),
            'status' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny($this->statusProvider->getCreateStatuses()))
        ];
    }


    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->collaboratorFromRequestService->getCollaboratorAttributes($request);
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Collaborator::class),
            new ValidationMiddleware($this),
            $this->mutateCreateCollaboratorArguments,
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Create, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}