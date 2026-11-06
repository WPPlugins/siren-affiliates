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
use Siren\Recipes\Service\Adapters\RecipePayloadAdapter;
use Siren\Recipes\Service\Middleware\RecipeValidationMiddleware;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipePreviewBuilder;
use Siren\Recipes\Service\Services\RecipeImportRequestReader;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for previewing a recipe without applying it.
 *
 * Validates the recipe payload and returns a formatted preview of what would
 * be created. This is a read-only operation - no entities are created.
 *
 * Endpoint: POST /recipes/preview
 *
 * @see \Siren\Recipes\Service\Adapters\RecipePayloadAdapter
 */
class PreviewRecipe implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected RecipesServiceConfigurationProvider $config;
    protected RecipePayloadAdapter $payloadAdapter;
    protected RecipeSchemaValidator $validator;
    protected RecipePreviewBuilder $previewBuilder;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected RecipeImportRequestReader $reader;

    public function __construct(
        Response                              $response,
        RecipesServiceConfigurationProvider   $config,
        RecipePayloadAdapter                  $payloadAdapter,
        RecipeSchemaValidator                 $validator,
        RecipePreviewBuilder                  $previewBuilder,
        LoggerStrategy                        $logger,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        RecipeImportRequestReader $reader
    ) {
        $this->reader = $reader;
        $this->response = $response;
        $this->config = $config;
        $this->payloadAdapter = $payloadAdapter;
        $this->validator = $validator;
        $this->previewBuilder = $previewBuilder;
        $this->logger = $logger;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Preview the recipe by validating and formatting the payload.
     *
     * Converts the request to a RecipePayload (validation already handled by middleware),
     * then returns a formatted preview of what would be created.
     *
     * @param Request $request The HTTP request containing the recipe payload
     * @return Response The response with preview details
     */
    public function getResponse(Request $request): Response
    {
        try {
            // The same import options apply takes, so a configuration-only
            // preview shows what that import brings in and nothing more.
            $payload = $this->payloadAdapter->fromArray($this->reader->recipe($request->getParams()));

            $this->response->setJson([
                'success' => true,
                'preview' => $this->previewBuilder->build($payload),
            ])->setStatus(200);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when previewing the recipe.', 500);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/preview';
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
            new RecipeValidationMiddleware($this->validator, $this->reader),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
