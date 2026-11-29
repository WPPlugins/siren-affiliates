<?php

namespace Siren\Jobs\Service\Rest;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Core\Events\JobPolled;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Middleware\AuthorizeJobAccessMiddleware;
use Siren\Jobs\Service\Middleware\LoadJobMiddleware;
use Siren\Jobs\Service\Providers\JobsServiceConfigurationProvider;
use Siren\Jobs\Service\Services\JobService;

/**
 * GET /jobs/{jobId} — type-agnostic job poll.
 *
 * Loads the job by id (404 on miss / cross-tenant), then runs a
 * per-type access check via {@see AuthorizeJobAccessMiddleware} so
 * each executor's domain decides who gets to see its jobs (recipe
 * imports gate on RecipeAccess, repair jobs on UtilitiesAccess, etc.).
 *
 * Replaces the per-domain repair-flavored polling endpoint that used
 * to live at /utilities/repairs/jobs/{jobId}. Domains that need
 * richer projections (e.g. {@see \Siren\Recipes\Service\Rest\GetRecipeImport})
 * still expose their own typed polling endpoints; this generic one is
 * for callers that only need framework-level progress.
 */
class GetJob implements Controller, HasMiddleware, HasInterceptors, HasValidations
{
    use WithEndpointBase;

    public function __construct(
        protected Response                          $response,
        JobsServiceConfigurationProvider            $endpointBaseConfigProvider,
        protected LoadJobMiddleware                 $loadJob,
        protected AuthorizeJobAccessMiddleware      $authorizeJob,
        protected ResponseNormalizerInterceptor     $responseNormalizerInterceptor,
        protected EventStrategy                     $events,
        protected JobService                        $jobs
    ) {
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        /** @var Job $job */
        $job = $request->getParam(LoadJobMiddleware::JOB_PARAM);
        // A listener may move a queued job on first, where no worker takes
        // tasks promptly ({@see JobPolled}), so a queued job is read again.
        // It does so only for a caller who could have started the job.
        $this->events->broadcast(new JobPolled($job, $this->authorizeJob->mayRun($request, $job)));
        if ($job->getStatus() === Job::STATUS_QUEUED) {
            $job = $this->jobs->getByJobId($job->getJobId());
        }
        $result = $job->getResult();

        return $this->response->setJson([
            'success' => true,
            'jobId' => $job->getJobId(),
            'type' => $job->getType(),
            'subtype' => $job->getSubtype(),
            'status' => $job->getStatus(),
            'totalItems' => $job->getTotalItems(),
            'processedItems' => $job->getProcessedItems(),
            'failedItems' => $job->getFailedItems(),
            'progress' => $job->getProgress(),
            'message' => is_string($result['message'] ?? null) ? $result['message'] : null,
            'errorMessage' => $job->getErrorMessage(),
            'dateCreated' => $job->getCreatedDate()->format(\DateTime::ATOM),
            'completedDate' => $job->getCompletedDate()?->format(\DateTime::ATOM),
        ])->setStatus(200);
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

    protected function getEndpointTail(): string
    {
        return '/(?P<jobId>[a-zA-Z0-9]+)';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->loadJob,
            $this->authorizeJob,
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
