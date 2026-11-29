<?php

namespace Siren\Jobs\Core\Interfaces;

use DateTimeImmutable;
use Siren\Jobs\Core\Models\Job;

/**
 * Work an email job must finish once its email went, as part of the job
 * itself, such as recording which rule reached whom.
 *
 * {@see \Siren\Jobs\Service\Executors\SendEmailJobExecutor} runs each step
 * registered for the job's kind after it saves the send mark and announces
 * the send, with the mark's time. The email went, so whatever a step does,
 * the job's record says it was sent, and a step's failure never reads as a
 * failed send:
 *
 * - A step that throws {@see \PHPNomad\Datastore\Exceptions\DatastoreErrorException},
 *   a failure that may clear, fails the try as a retryable one. The job is
 *   tried again under its retry policy, and the retry runs the steps that
 *   haven't finished without sending or announcing again.
 * - Any other throw fails the job at once, since another try would fail
 *   the same way.
 * - Each failure is logged by the executor with `jobId`, `orgId`, `kind`
 *   and the step's class under `step`.
 *
 * The send is announced at least once. A run that dies between announcing
 * and saving that it did announces again, so a listener for the send may
 * hear it twice.
 *
 * Once every step finished, the job marks them done (`stepsDoneAt`). A step
 * runs at least once per send and may run again after a failure, so it has
 * to give the same result each time.
 *
 * Register a step for a kind through
 * {@see \Siren\Jobs\Core\Events\EmailComposerRegistryInitiated::addSentStep()}.
 */
interface SentEmailStep
{
    /**
     * @param DateTimeImmutable $sentAt The time the job recorded the send, in UTC.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException A failure that may clear, which the job retries.
     * @throws \Throwable Anything else, which fails the job at once.
     */
    public function afterSent(Job $job, DateTimeImmutable $sentAt): void;
}
