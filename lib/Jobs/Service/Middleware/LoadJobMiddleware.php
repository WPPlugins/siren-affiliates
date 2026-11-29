<?php

namespace Siren\Jobs\Service\Middleware;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Jobs\Service\Services\JobService;

/**
 * Loads the {@see \Siren\Jobs\Core\Models\Job} matching the request's
 * `jobId` param and stashes it under {@see JOB_PARAM} for downstream
 * middleware and the controller. 404s when the id is unknown.
 *
 * Type-agnostic on purpose: the generic /jobs/{jobId} polling endpoint
 * accepts any job type. Authorization is dispatched separately by
 * {@see AuthorizeJobAccessMiddleware}, which reads the loaded job's
 * type to decide which access policy to enforce.
 *
 * Tenant scoping is enforced inside the datastore layer (see
 * {@see \Siren\Jobs\Service\Datastores\Job\JobDatabaseDatastoreHandler}),
 * so a 404 here also covers cross-tenant lookup attempts — the row
 * exists in the table but isn't visible to the current org.
 */
class LoadJobMiddleware implements Middleware
{
    public const JOB_PARAM = '_job';

    public function __construct(protected JobService $jobs)
    {
    }

    public function process(Request $request): void
    {
        $jobId = (string) $request->getParam('jobId');

        try {
            $job = $this->jobs->getByJobId($jobId);
        } catch (RecordNotFoundException $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
            throw new RestException('Job not found.', ['jobId' => $jobId], 404); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        $request->setParam(self::JOB_PARAM, $job);
    }
}
