<?php

namespace Siren\Recipes\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Service\Services\JobService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;
use Siren\Recipes\Service\Projections\RecipeImportJobProjection;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;

/**
 * GET /recipes/imports — recent recipe-import jobs for the tenant.
 *
 * Drives the /recipes/imports list screen. Filters the generic jobs
 * table by type='recipe_import' so debug/repair jobs don't leak into
 * the import history. Projection handled by
 * {@see RecipeImportJobProjection} so list rows stay in lockstep with
 * the detail endpoint.
 */
class ListRecipeImports implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response                              $response,
        protected RecipesServiceConfigurationProvider   $config,
        protected JobService                            $jobs,
        protected RecipeImportJobProjection             $projection,
        AuthPolicyEvaluatorService                      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                  $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor         $responseNormalizerInterceptor,
        protected OpportunityIdResponseInterceptor      $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    public function getResponse(Request $request): Response
    {
        $limit = (int) ($request->getParam('limit') ?? 25);
        $jobs = $this->jobs->listRecent(RecipeImportJobExecutor::TYPE, [], $limit);

        return $this->response->setJson([
            'success' => true,
            'items' => array_map([$this->projection, 'toListItem'], $jobs),
        ])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/imports';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, RecipeAccess::class),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
