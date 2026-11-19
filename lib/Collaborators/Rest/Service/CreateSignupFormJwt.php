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
use Siren\Collaborators\Core\Models\CollaboratorApplications;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Core\Interfaces\PlanGate;

/**
 * Signs the settings of a registration form block: the programs a signup joins,
 * and the distributors and collaborator groups, when the plan includes them.
 *
 * `distributorIds` and `groupIds` are optional. Naming any needs a plan with
 * distributors or collaborator groups, and a plan without them is refused with
 * the answer the distributor and group routes give. An empty list is always
 * accepted, so the editor can clear a list. Each id must exist in the caller's
 * scope, checked by the records' own domains
 * ({@see \Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory}).
 * A token with no distributor or group carries neither claim.
 */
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
    protected PlanGate $plan;

    /** The lists a form may name only on a plan with the capability. */
    protected const PLAN_GATED_LISTS = [
        'distributorIds' => Capabilities::Distributors,
        'groupIds' => Capabilities::CollaboratorGroups,
    ];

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
        ProgramDatastore $programs,
        PlanGate $plan
    )
    {
        $this->plan = $plan;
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

        foreach (array_keys(self::PLAN_GATED_LISTS) as $claim) {
            $ids = $request->getParam($claim);

            if (is_array($ids) && $ids !== []) {
                $tokenBuilder->set($claim, array_values(array_map('intval', $ids)));
            }
        }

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
            // Building a signup form is building an application form, the
            // permission Siren Cloud's form routes check too.
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, CollaboratorApplications::class),
            // A list the plan leaves out is refused before it is checked.
            new CallbackMiddleware(function (Request $request): void {
                foreach (self::PLAN_GATED_LISTS as $param => $capability) {
                    if ((array) ($request->getParam($param) ?? []) !== []) {
                        $this->plan->middlewareFor($capability)->process($request);
                    }
                }
            }),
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
            'distributorIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()),
            'groupIds' => (new ValidationSet())->addValidation(fn() => IsListOf::ofIds()),
            'statusOnSignup' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsOneOf(['pending', 'active'])),
            'approveExisting' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsBoolean()),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}