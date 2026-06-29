<?php

namespace Siren\Recipes\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Service\Services\JobService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;
use Siren\Recipes\Service\Projections\RecipeImportJobProjection;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;

/**
 * GET /recipes/imports/{jobId} — poll a single recipe-import job.
 *
 * 404 if the jobId doesn't exist or doesn't match the recipe-import
 * type (a debug/repair job with the same id can't be fetched here;
 * that surface lives under /utilities/repairs/...). The response shape is
 * produced by {@see RecipeImportJobProjection} so ApplyRecipe,
 * GetRecipeImport, and ListRecipeImports all stay in lockstep.
 */
class GetRecipeImport implements Controller, HasMiddleware, HasInterceptors, HasValidations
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
        try {
            $job = $this->jobs->getByJobId((string) $request->getParam('jobId'));
        } catch (RecordNotFoundException $e) {
            return $this->response->setError('Recipe import job not found.', 404);
        }

        if ($job->getType() !== RecipeImportJobExecutor::TYPE) {
            return $this->response->setError('Recipe import job not found.', 404);
        }

        return $this->response->setJson(
            ['success' => true] + $this->projection->toDetail($job)
        )->setStatus(200);
    }

    /** @return array<string, ValidationSet> */
    public function getValidations(): array
    {
        return [
            'jobId' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn () => new IsType(BasicTypes::String)),
        ];
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/imports/(?P<jobId>[a-zA-Z0-9]+)';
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
