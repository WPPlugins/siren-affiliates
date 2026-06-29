<?php

namespace Siren\Jobs\Service\Middleware;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\AuthorizationMiddleware;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Services\JobExecutorRegistryService;

/**
 * Per-job-type access dispatch for the generic /jobs/{jobId} polling
 * endpoint. Reads the {@see Job} loaded by {@see LoadJobMiddleware},
 * resolves its registered {@see \Siren\Jobs\Core\Interfaces\JobExecutor}
 * via the registry, calls
 * {@see \Siren\Jobs\Core\Interfaces\JobExecutor::getAccessClass()} to
 * find the access-policy marker the executor's domain owns, and runs a
 * standard {@see ActionTypes::Read} authorization check against it.
 *
 * This is what keeps job polling type-correct: a recipe-import job is
 * gated by RecipeAccess; a repair job is gated by UtilitiesAccess; a
 * future telemetry job would gate on its own access class — the Jobs
 * domain itself stays out of the policy business.
 *
 * 404s (not 403s) when the job's type has no registered executor — the
 * job belongs to a domain we can't authorize for, so we treat it as if
 * the row didn't exist rather than leaking a clue about its presence.
 *
 * Must run AFTER LoadJobMiddleware so the job is on the request.
 */
class AuthorizeJobAccessMiddleware implements Middleware
{
    public function __construct(
        protected JobExecutorRegistryService $registry,
        protected AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected CurrentContextResolverStrategy $currentContextResolver
    ) {
    }

    public function process(Request $request): void
    {
        /** @var Job|null $job */
        $job = $request->getParam(LoadJobMiddleware::JOB_PARAM);
        if (!$job instanceof Job) {
            throw new RestException(
                'Job lookup did not run before authorization.',
                [],
                500
            );
        }

        $executor = $this->registry->find($job->getType());
        if ($executor === null) {
            throw new RestException(
                'Job not found.',
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                ['jobId' => $job->getJobId()],
                404
            );
        }

        $accessClass = $executor::getAccessClass();

        $authMiddleware = new AuthorizationMiddleware(
            $this->authPolicyEvaluatorService,
            $this->currentContextResolver->getCurrentContext(),
            new Action(ActionTypes::Read, $accessClass)
        );

        $authMiddleware->process($request);
    }
}
