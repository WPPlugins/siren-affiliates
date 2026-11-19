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
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Core\Interfaces\JobContext;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Recipes\Service\Adapters\RecipePayloadAdapter;
use Siren\Recipes\Service\Executors\RecipeImportJobExecutor;
use Siren\Recipes\Service\Middleware\RecipeValidationMiddleware;
use Siren\Recipes\Service\Middleware\RecipeVariableAnswersMiddleware;
use Siren\Recipes\Service\Projections\RecipeImportJobProjection;
use Siren\Recipes\Service\Providers\RecipesServiceConfigurationProvider;
use Siren\Recipes\Service\Services\RecipeImportRequestReader;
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
 * Import options ride beside the recipe as their own parameters
 * ({@see \Siren\Recipes\Core\Models\RecipeImportOptions}): `configurationOnly`
 * leaves out the recipe's collaborators, group members and mappings,
 * `paused` creates its programs and distributors inactive, and `source`
 * says where the recipe came from, such as a CSV file. An apply that
 * names its import with `importKey` runs once per org: a second apply under
 * the same key answers 409 with the earlier job's id, under the type
 * {@see self::ALREADY_APPLIED}. An apply with no key runs every time, as it
 * always has.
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

    /** The error type a second apply under the same import key answers with. */
    public const ALREADY_APPLIED = 'RECIPE_ALREADY_APPLIED';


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
        protected OpportunityIdResponseInterceptor      $opportunityIdResponseInterceptor,
        protected RecipeImportRequestReader             $reader,
        protected RecipeVariableAnswersMiddleware       $variableAnswers,
        protected ?CurrentMemberId                      $member = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $params = $request->getParams();
            $options = $this->reader->options($params);
            $recipe = $this->reader->recipe($params);
            $recipePayload = $this->payloadAdapter->fromArray($recipe);
            $perStanzaTotals = $this->stanzaCounter->count($recipePayload);
            $payload = [
                'recipe' => $recipe,
                'phase' => RecipeImportJobExecutor::PHASE_SETUP,
                'offset' => 0,
                'totals' => $perStanzaTotals,
                'options' => $options->toArray(),
            ];
            $progress = [
                JobContext::KEY_TOTAL => (int) array_sum($perStanzaTotals),
                JobContext::KEY_PROCESSED => 0,
                JobContext::KEY_FAILED => 0,
                'perStanzaTotals' => $perStanzaTotals,
                'perStanzaProcessed' => array_fill_keys(array_keys($perStanzaTotals), 0),
            ];
            $importKey = $this->reader->importKey($options);

            if ($importKey === null) {
                // No key: apply as always. Applying a recipe again is how a
                // merchant updates the parts that apply as updates, such as
                // its notification rules.
                $job = $this->jobs->enqueue(RecipeImportJobExecutor::TYPE, $payload, null, $progress);
            } else {
                // A named import runs once per org. The job's own
                // idempotency key is the guard, unique per org, so a
                // refresh, a retry or a second tab cannot import it twice.
                // An import that failed is opened again instead.
                $job = $this->jobs->enqueueOnce($importKey, RecipeImportJobExecutor::TYPE, $payload, null, $progress);

                if ($job === null) {
                    return $this->alreadyApplied($importKey);
                }
            }

            // Where the recipe came from, and the member who applied it, ride
            // on the result, which every later phase keeps. The imports list
            // shows the source, and the import's notes name the member.
            $kept = [];

            if ($options->source !== null) {
                $kept['source'] = $options->source;
            }

            $memberId = $this->member?->get();

            if ($memberId !== null) {
                $kept[RecipeImportJobExecutor::ACTOR_RESULT_KEY] = $memberId;
            }

            if ($kept !== []) {
                $job = $this->jobs->saveResult($job, $kept + $job->getResult());
            }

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

    /**
     * The answer when this org already holds an import under the same key:
     * 409, naming the earlier import so the caller can open it.
     *
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function alreadyApplied(string $importKey): Response
    {
        $existing = $this->jobs->findByIdempotencyKey($importKey);

        return $this->response->setJson([
            'error' => [
                'message' => 'This recipe has already been applied here. Open the earlier import to see what it created.',
                'context' => [
                    'type' => self::ALREADY_APPLIED,
                    'jobId' => $existing?->getJobId(),
                    'status' => $existing?->getStatus(),
                ],
            ],
        ])->setStatus(409);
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
            new RecipeValidationMiddleware($this->validator, $this->reader),
            $this->variableAnswers,
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
