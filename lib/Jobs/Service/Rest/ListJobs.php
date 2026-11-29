<?php

namespace Siren\Jobs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\AuthorizationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\CallbackMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Jobs\Core\Models\Job;
use Siren\Jobs\Service\Providers\JobsServiceConfigurationProvider;
use Siren\Jobs\Service\Services\JobExecutorRegistryService;
use Siren\Jobs\Service\Services\JobService;
use Siren\Organizations\Core\Models\OrgWideRecords;

/**
 * GET /jobs?type={type}: the newest jobs of one type, such as the emails
 * waiting to go out (`send_email`), newest first.
 *
 * `subtype` narrows the list, such as to one kind of email. An email job
 * also names its `recipient`, so an admin can see whether a collaborator's
 * email was queued, sent or failed.
 *
 * The caller needs the read access the type's executor names, the same as
 * reading one of its jobs ({@see GetJob}), and must see the whole org
 * ({@see OrgWideRecords}). A job has no owner to filter by, and a collaborator
 * holds Read on Collaborator for their own profile, which would otherwise let
 * them list every invitation the org sent.
 */
class ListJobs implements Controller, HasMiddleware, HasInterceptors, HasValidations
{
    use WithEndpointBase;

    /** The most jobs one request lists. */
    public const MAX_LIMIT = 100;

    public function __construct(
        protected Response $response,
        JobsServiceConfigurationProvider $endpointBaseConfigProvider,
        protected JobService $jobs,
        protected JobExecutorRegistryService $registry,
        protected AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected CurrentContextResolverStrategy $currentContextResolver,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected LoggerStrategy $logger
    ) {
        $this->endpointBaseConfigProvider = $endpointBaseConfigProvider;
    }

    public function getResponse(Request $request): Response
    {
        $subtype = $request->getParam('subtype');
        $limit = max(1, min(self::MAX_LIMIT, (int) ($request->getParam('limit') ?? 25)));

        try {
            $jobs = $this->jobs->listRecent((string) $request->getParam('type'), [], $subtype === null ? $limit : self::MAX_LIMIT);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('The jobs could not be read.', 500);
        }

        $items = [];

        foreach ($jobs as $job) {
            if ($subtype !== null && $job->getSubtype() !== (string) $subtype) {
                continue;
            }

            $items[] = $this->summary($job);

            if (count($items) >= $limit) {
                break;
            }
        }

        return $this->response->setJson(['jobs' => $items])->setStatus(200);
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(Job $job): array
    {
        $payload = $job->getPayload();

        return [
            'jobId' => $job->getJobId(),
            'type' => $job->getType(),
            'subtype' => $job->getSubtype(),
            'status' => $job->getStatus(),
            'recipient' => is_string($payload['recipient'] ?? null) ? $payload['recipient'] : null,
            'errorMessage' => $job->getErrorMessage(),
            'dateCreated' => $job->getCreatedDate()->format(\DateTime::ATOM),
            'completedDate' => $job->getCompletedDate()?->format(\DateTime::ATOM),
        ];
    }

    /** @return array<string, ValidationSet> */
    public function getValidations(): array
    {
        return [
            'type' => (new ValidationSet())
                ->setRequired()
                ->addValidation(fn () => new IsType(BasicTypes::String)),
            'subtype' => (new ValidationSet())
                ->addValidation(fn () => new IsType(BasicTypes::String)),
        ];
    }

    protected function getEndpointTail(): string
    {
        return '';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            new ValidationMiddleware($this),
            new CallbackMiddleware(function (Request $request): void {
                $executor = $this->registry->find((string) $request->getParam('type'));

                if ($executor === null) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                    throw new RestException('No jobs of that type.', ['type' => (string) $request->getParam('type')], 404); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                }

                (new AuthorizationMiddleware(
                    $this->authPolicyEvaluatorService,
                    $this->currentContextResolver->getCurrentContext(),
                    new Action(ActionTypes::Read, $executor::getAccessClass())
                ))->process($request);

                (new AuthorizationMiddleware(
                    $this->authPolicyEvaluatorService,
                    $this->currentContextResolver->getCurrentContext(),
                    new Action(ActionTypes::Read, OrgWideRecords::class)
                ))->process($request);
            }),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
