<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Validations\Core\InOrder;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsEmailAddress;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsBoolean;
use Siren\Validations\Core\IsText;
use Siren\Core\Interfaces\RunsInUnitOfWork;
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
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ParseJwtMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsEmail;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Interfaces\SignupFormProgramIds;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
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

class SubmitCollaboratorRequest implements Controller, HasMiddleware, HasValidations, HasInterceptors, RunsInUnitOfWork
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
    protected SignupFormTenantBinding $tenantBinding;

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
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        SignupFormTenantBinding $tenantBinding,
        protected ?SignupFormProgramIds $programIds = null,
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
        $this->tenantBinding = $tenantBinding;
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
            $request->getParam('jwt.approveExisting'),
            null,
            $this->claimedIds($request, 'jwt.distributorIds'),
            $this->claimedIds($request, 'jwt.groupIds')
        );

        $this->collaboratorSubmissionService->submitCollaboratorRequest(
            new CollaboratorSubmissionReceived($collaboratorBuilder, $submissionBuilder, 'siren_rest_api')
        );

        try {
            // Try to find the collaborator.
            $this->collaborators->findBy('email', $request->getParam('email'));
        } catch (RecordNotFoundException $e) {
            // On a store connected to Siren Cloud, an email that belongs to
            // another store's collaborator finds nothing here. The applicant
            // gets the same answer as a new sign-up.
            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setStatus(500);
            $this->response->setBody('Received a datastore error exception when submitting the collaborator request.');

            return $this->response;
        }

        return $this->response;
    }

    /**
     * The distributors or groups the token names, as whole ids. A token
     * signed before the form named any carries none. The submission service
     * adds a collaborator only to what the plan includes and what still
     * exists, so a token that outlives a plan change or a deleted record
     * still takes the signup.
     *
     * @return int[]
     */
    protected function claimedIds(Request $request, string $param): array
    {
        $ids = $request->getParam($param);

        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            new CallbackMiddleware(function (Request $request): void {
                // A missing or non-string token must be a 400, not a type error.
                if (!is_string($request->getParam('jwt'))) {
                    throw new RestException('Invalid Token', [], 400);
                }
            }),
            new ParseJwtMiddleware($this->jwtService),
            // The token decides which organization this signup is for. The
            // visitor's own session never does.
            new CallbackMiddleware(function (Request $request): void {
                $claims = $request->getParam('jwt');
                $this->tenantBinding->bind(is_array($claims) ? $claims : []);
            }),
            // A token issued before the site's record ids changed names its
            // programs, distributors and groups by their old ids. A token
            // that names no distributors or groups keeps naming none.
            new CallbackMiddleware(function (Request $request): void {
                $claims = $request->getParam('jwt');

                if ($this->programIds !== null && is_array($claims)) {
                    $current = ['programIds' => $this->programIds->programIds($claims)];

                    if (array_key_exists('distributorIds', $claims)) {
                        $current['distributorIds'] = $this->programIds->distributorIds($claims);
                    }

                    if (array_key_exists('groupIds', $claims)) {
                        $current['groupIds'] = $this->programIds->groupIds($claims);
                    }

                    $request->setParam('jwt', $current + $claims);
                }
            }),
            new ValidationMiddleware($this)
        ];
    }

    public function getValidations(): array
    {
        return [
            'fullName' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Collaborator::FULL_NAME_LENGTH, 1)),
            'nickname' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Collaborator::NICKNAME_LENGTH)),
            'jwt.programIds' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new InOrder(
                    IsListOf::ofIds(),
                    new IdsExist($this->programDatastore, $this->logger)
                )),
            'jwt.distributorIds' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofIds()),
            'jwt.groupIds' => (new ValidationSet())
                ->addValidation(fn() => IsListOf::ofIds()),
            'jwt.approveExisting' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsBoolean()),
            'jwt.statusOnSignup' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsOneOf(['pending', 'active'])),
            'email' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn() => new IsEmailAddress(Collaborator::EMAIL_LENGTH)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}