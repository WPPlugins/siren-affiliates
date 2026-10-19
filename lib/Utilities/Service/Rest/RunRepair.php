<?php

namespace Siren\Utilities\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Utilities\Service\Executors\RepairJobExecutor;
use Siren\Utilities\Service\Middleware\FilterRepairArgsMiddleware;
use Siren\Utilities\Service\Middleware\RepairJobLiveGuardMiddleware;
use Siren\Utilities\Service\Middleware\RequireAllowedRepairMiddleware;
use Siren\Utilities\Service\Middleware\RequireKnownRepairMiddleware;
use Siren\Utilities\Service\Providers\UtilitiesServiceConfigurationProvider;
use Siren\Utilities\Service\Services\RepairActionService;
use Siren\Utilities\Service\Validations\RepairActionExists;
use Siren\Jobs\Core\Tasks\JobTask;
use Siren\Jobs\Service\Services\JobService;

/**
 * POST /utilities/repairs/{id} — enqueue a repair job and dispatch it.
 *
 * Replaces the pre-refactor synchronous runner. Repairs now share the
 * Jobs framework: enqueue a Job of type='repair' with
 * subtype=$repairId, dispatch a JobTask, and return 202 + jobId. The
 * frontend polls GET /jobs/{jobId} for progress.
 *
 * All the "should I even dispatch this?" logic lives in middleware:
 *  - {@see RequireKnownRepairMiddleware} answers 404 when the id is not a
 *    registered repair, so no job is queued for it.
 *  - {@see FilterRepairArgsMiddleware} — narrows request params to the
 *    action's declared arg schema.
 *  - {@see RepairJobLiveGuardMiddleware} — returns 409 when a job of
 *    the same repair id is already queued or running for the tenant.
 *
 * Controller body is a single enqueue + dispatch + refetch + response.
 */
class RunRepair implements Controller, HasMiddleware, HasInterceptors, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;

    public function __construct(
        protected Response                              $response,
        UtilitiesServiceConfigurationProvider $endpointBaseConfigProvider,
        protected RepairActionService                   $repairs,
        protected JobService                            $jobs,
        protected TaskStrategy                          $tasks,
        protected LoggerStrategy                        $logger,
        AuthPolicyEvaluatorService                      $authPolicyEvaluatorService,
        CurrentContextResolverStrategy                  $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor         $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        $id = (string) $request->getParam('id');
        $args = $request->getParam(FilterRepairArgsMiddleware::ARGS_PARAM) ?? [];

        try {
            $job = $this->jobs->enqueue(
                RepairJobExecutor::TYPE,
                ['args' => $args],
                $id
            );
            $this->tasks->dispatch(new JobTask($job->getJobId()));

            $refreshed = $this->jobs->getByJobId($job->getJobId());
            $result = $refreshed->getResult();

            return $this->response->setJson([
                'success' => true,
                'id' => $id,
                'jobId' => $refreshed->getJobId(),
                'status' => $refreshed->getStatus(),
                'message' => is_string($result['message'] ?? null)
                    ? $result['message']
                    : $refreshed->getErrorMessage(),
            ])->setStatus(202);
        } catch (\Exception $e) {
            $this->logger->logException($e);
            return $this->response->setJson([
                'success' => false,
                'id' => $id,
                'message' => $e->getMessage(),
            ])->setStatus(500);
        }
    }

    protected function getEndpointTail(): string
    {
        return '/repairs/(?P<id>[a-z0-9-]+)';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, UtilitiesAccess::class),
            // After auth, before anything is queued: an unknown id is a 404.
            new RequireKnownRepairMiddleware($this->repairs),
            // A known repair the platform keeps from this caller is a 403.
            new RequireAllowedRepairMiddleware($this->repairs),
            new FilterRepairArgsMiddleware($this->repairs),
            new RepairJobLiveGuardMiddleware($this->jobs, $this->repairs),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }

    /**
     * Describes the id parameter for callers that read a route's validations.
     *
     * Nothing runs these for this route. The unknown-id check that answers
     * the request is {@see RequireKnownRepairMiddleware}.
     *
     * @return array<string, ValidationSet>
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn () => new IsType(BasicTypes::String))
                ->addValidation(fn () => new RepairActionExists($this->repairs)),
        ];
    }
}
