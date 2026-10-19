<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Validations\Core\IsListOf;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsBoolean;
use DateTime;
use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Programs\Core\Models\Program;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class CreateSignupFormJwt implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    protected EventStrategy $event;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected LoggerStrategy $logger;
    protected JwtService $jwtService;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected SignupFormTenantBinding $tenantBinding;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ProgramDatastore $programs;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        Response                                  $response,
        CurrentContextResolverStrategy            $contextResolverStrategy,
        JwtService                                $jwtService,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        LoggerStrategy                            $logger,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        SignupFormTenantBinding $tenantBinding,
        ReferencedRecordsMiddlewareFactory $references,
        ProgramDatastore $programs
    )
    {
        $this->references = $references;
        $this->programs = $programs;
        $this->jwtService = $jwtService;
        $this->logger = $logger;
        $this->response = $response;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->tenantBinding = $tenantBinding;
    }

    public function getResponse(Request $request): Response
    {
        $tokenBuilder = (new JwtPayloadBuilder())
            ->setIssuer('siren-signup-form-endpoint')
            ->setIssuedAt(new DateTime())
            ->set('programIds', $request->getParam('programIds'))
            ->set('approveExisting', $request->getParam('approveExisting'))
            ->set('statusOnSignup', $request->getParam('statusOnSignup'));

        // On a multi-org platform the token must name the org it speaks for.
        foreach ($this->tenantBinding->getClaims() as $claim => $value) {
            $tokenBuilder->set($claim, $value);
        }

        $this->response->setJson(['token' => $this->jwtService->encodeJwt($tokenBuilder->build())]);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Program::class),
            new ValidationMiddleware($this),
            // Every record this request names must exist in the caller's scope.
            $this->references->forSubject('signup-form', [
                'programIds' => $this->programs,
            ]),
        ];
    }

    protected function getEndpointTail(): string
    {
        return '/create-signup-form-jwt';
    }

    public function getValidations(): array
    {
        return [
            'programIds' => (new ValidationSet())->setRequired()->addValidation(fn() => IsListOf::ofIds()),
            'statusOnSignup' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf(['pending', 'active'])),
            'approveExisting' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsBoolean()),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}