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
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Adapters\RecipePayloadAdapter;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;
use Siren\Recipes\Service\Middleware\RecipeValidationMiddleware;
use Siren\Recipes\Service\Projections\RecipeImportJobProjection;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;
use Siren\Recipes\Service\Services\RecipeStanzaCounter;

/**
 * POST /recipes/apply — enqueue a recipe-import job and dispatch it.
 *
 * Creates a generic {@see \Siren\Jobs\Core\Models\Job} row of type
 * 'recipe_import' with the full recipe payload, initial phase='setup',
 * and per-stanza totals under Job::progress. Dispatches a single
 * {@see JobTask} — the framework routes it to
 * {@see RecipeImportJobExecutor} and drives the multi-phase import.
 *
 * Returns 202 with the fresh job snapshot. A tiny recipe that fits
 * entirely in the setup phase under a synchronous TaskStrategy will
 * be terminal by the time the snapshot is refetched; recipes that
 * need collaborator or mapping continuations will come back as
 * queued/running and the frontend polls GET /recipes/imports/{jobId}
 * until terminal.
 *
 * Endpoint: POST /recipes/apply
 */
class ApplyRecipe implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response                              $response,
        protected RecipesServiceConfigurationProvider   $config,
        protected JobService                            $jobs,
        protected TaskStrategy                          $tasks,
        protected RecipeSchemaValidator                 $validator,
        protected RecipePayloadAdapter                  $payloadAdapter,
        protected RecipeStanzaCounter                   $stanzaCounter,
        protected RecipeImportJobProjection             $projection,
        protected LoggerStrategy                        $logger,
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
            $recipe = $request->getParams();
            $recipePayload = $this->payloadAdapter->fromArray($recipe);
            $perStanzaTotals = $this->stanzaCounter->count($recipePayload);

            $job = $this->jobs->enqueue(
                RecipeImportJobExecutor::TYPE,
                [
                    'recipe' => $recipe,
                    'phase' => RecipeImportJobExecutor::PHASE_SETUP,
                    'offset' => 0,
                    'totals' => $perStanzaTotals,
                ],
                null,
                [
                    JobContext::KEY_TOTAL => (int) array_sum($perStanzaTotals),
                    JobContext::KEY_PROCESSED => 0,
                    JobContext::KEY_FAILED => 0,
                    'perStanzaTotals' => $perStanzaTotals,
                    'perStanzaProcessed' => array_fill_keys(array_keys($perStanzaTotals), 0),
                ]
            );

            $this->tasks->dispatch(new JobTask($job->getJobId()));

            $refreshed = $this->jobs->getByJobId($job->getJobId());
            $this->response->setJson(
                ['success' => true] + $this->projection->toDetail($refreshed)
            )->setStatus(202);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when applying the recipe.', 500);
        }

        return $this->response;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/apply';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, RecipeAccess::class),
            new RecipeValidationMiddleware($this->validator),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
