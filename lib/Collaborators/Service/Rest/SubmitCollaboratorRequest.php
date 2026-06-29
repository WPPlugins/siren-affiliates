<?php

namespace Siren\Collaborators\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ParseJwtMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsEmail;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionReceived;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorAdapter;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Services\CollaboratorSubmissionService;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class SubmitCollaboratorRequest implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use WithEndpointBase;

    protected EventStrategy $event;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorDatastore $collaborators;
    protected CollaboratorAdapter $adapter;
    protected LoggerStrategy $logger;
    protected ProgramDatastore $programDatastore;
    protected CollaboratorSubmissionService $collaboratorSubmissionService;
    protected JwtService $jwtService;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        Response                                  $response,
        ProgramDatastore                          $programs,
        CurrentContextResolverStrategy            $contextResolverStrategy,
        CollaboratorDatastore                     $collaborators,
        CollaboratorAdapter                       $collaboratorAdapter,
        LoggerStrategy                            $logger,
        CollaboratorSubmissionService             $collaboratorSubmissionService,
        JwtService                                $jwtService,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    )
    {
        $this->jwtService = $jwtService;
        $this->logger = $logger;
        $this->programDatastore = $programs;
        $this->collaborators = $collaborators;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->adapter = $collaboratorAdapter;
        $this->collaboratorSubmissionService = $collaboratorSubmissionService;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    protected function getEndpointTail(): string
    {
        return '/submit-request';
    }

    public function getResponse(Request $request): Response
    {
        $collaboratorBuilder = new CollaboratorBuilder();
        $collaboratorBuilder
            ->setStatus($request->getParam('jwt.statusOnSignup'))
            ->setEmail($request->getParam('email'))
            ->setNickname($request->getParam('nickname'))
            ->setFullName($request->getParam('fullName'));

        $submissionBuilder = new CollaboratorSubmissionConfigurationFactory(
            $request->getParam('jwt.programIds'),
            $request->getParam('jwt.approveExisting')
        );

        $this->collaboratorSubmissionService->submitCollaboratorRequest(
            new CollaboratorSubmissionReceived($collaboratorBuilder, $submissionBuilder, 'siren_rest_api')
        );

        try {
            // Try to find the collaborator.
            $this->collaborators->findBy('email', $request->getParam('email'));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setStatus(500);
            $this->response->setBody('Received a datastore error exception when submitting the collaborator request.');

            return $this->response;
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            new ParseJwtMiddleware($this->jwtService),
            new ValidationMiddleware($this)
        ];
    }

    public function getValidations(): array
    {
        $requiredString = (new ValidationSet())->setRequired()
            ->addValidation(fn() => new IsType(BasicTypes::String));

        return [
            'fullName' => $requiredString,
            'nickname' => $requiredString,
            'jwt.programIds' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array))
                ->addValidation(fn() => new IdsExist($this->programDatastore, $this->logger)),
            'jwt.approveExisting' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Boolean)),
            'jwt.statusOnSignup' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsAny(['pending', 'active'])),
            'email' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsEmail())
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}