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
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Middleware\PrepareCollaboratorRecipeDataMiddleware;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipeExportBuilder;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint that serializes the live Siren configuration as a recipe JSON.
 *
 * Accepts an optional `include` query param (comma-separated stanza names).
 * Without it, every includable stanza is emitted. A companion `sizes=1` flag
 * returns only the per-stanza row counts so the UI can warn before the user
 * triggers a large download.
 *
 * Endpoint: GET /recipes/export
 */
class ExportRecipe implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response                              $response,
        protected RecipesServiceConfigurationProvider   $config,
        protected RecipeExportBuilder                   $builder,
        AuthPolicyEvaluatorService                      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                  $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor         $responseNormalizerInterceptor,
        protected OpportunityIdResponseInterceptor      $opportunityIdResponseInterceptor,
        protected PrepareCollaboratorRecipeDataMiddleware $prepareCollaboratorRecipeData,
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    public function getResponse(Request $request): Response
    {
        if ((int) $request->getParam('sizes') === 1) {
            return $this->response->setJson([
                'success' => true,
                'sizes' => $this->builder->countSizes(),
            ])->setStatus(200);
        }

        $include = $this->parseInclude($request->getParam('include'));
        $built = $this->builder->buildWithSkipped($include);

        return $this->response->setJson([
            'success' => true,
            'recipe' => $built['recipe'],
            // An empty list would serialize as a JSON array, so answer an object.
            'skipped' => $built['skipped'] === [] ? new \stdClass() : $built['skipped'],
        ])->setStatus(200);
    }

    /**
     * @return list<string>
     */
    protected function parseInclude(mixed $raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $parts = array_map('trim', explode(',', $raw));
        return array_values(array_filter($parts, static fn (string $p) => $p !== ''));
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/export';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, RecipeAccess::class),
            $this->prepareCollaboratorRecipeData,
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
