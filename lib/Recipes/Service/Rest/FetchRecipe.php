<?php

namespace Siren\Recipes\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipeFetchService;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for fetching a recipe from a JWT token.
 *
 * Accepts a JSON body with a "token" field containing a JWT, decodes it
 * to extract the recipe ID, and returns the full recipe data.
 *
 * Endpoint: POST /recipes/fetch
 *
 * @see \Siren\Recipes\Service\Services\RecipeFetchService
 */
class FetchRecipe implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected RecipesServiceConfigurationProvider $config;
    protected RecipeFetchService $fetchService;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                              $response,
        RecipesServiceConfigurationProvider   $config,
        RecipeFetchService                    $fetchService,
        LoggerStrategy                        $logger,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->response = $response;
        $this->config = $config;
        $this->fetchService = $fetchService;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Fetch a recipe using the JWT token from the request body.
     *
     * Extracts the "token" parameter from the request, delegates to
     * RecipeFetchService to verify and decode the JWT, fetches the recipe
     * data, and returns it as JSON.
     *
     * @param Request $request The HTTP request containing the JWT token
     * @return Response The response with recipe data or error
     */
    public function getResponse(Request $request): Response
    {
        $params = $request->getParams();
        $token = $params['token'] ?? null;

        if (empty($token) || !is_string($token)) {
            $this->response->setError('The token field is required.', 422);

            return $this->response;
        }

        try {
            $recipe = $this->fetchService->fetchFromToken($token);

            $this->response->setJson($recipe)->setStatus(200);
        } catch (RecipeFetchException $e) {
            $this->logger->logException($e);
            $this->response->setError($e->getMessage(), 422);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/fetch';
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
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
