<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\RegistryResponseInterceptor;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Interfaces\RegistryController;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Interfaces\SaleRuleProvider;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;

/**
 * GET /programs/sale-rules
 *
 * Lists the registered sale rules, for the "Sale rules" block of the program
 * and distributor builders: each rule's id, its name, its sentence and
 * whether a record with nothing saved has it on (`default`).
 *
 * Every edition ships it, since every edition has the first rule.
 */
class GetSaleRules implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        protected Response                   $response,
        ProgramsServiceConfigurationProvider $config,
        CurrentContextResolverStrategy       $currentContextResolver,
        protected SaleRuleProvider           $rules,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->rules->getAll())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/sale-rules';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new RegistryResponseInterceptor(static fn(object $rule): array => $rule instanceof SaleRule ? ['default' => $rule->isOnByDefault()] : []),
            $this->responseNormalizerInterceptor,
        ];
    }
}
