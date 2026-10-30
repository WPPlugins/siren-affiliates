<?php

namespace Siren\Jobs\Core\Interfaces;

use Siren\Jobs\Core\Models\Job;

/**
 * Runs one type of background job. Implementations are registered via
 * the {@see \Siren\Jobs\Core\Events\JobExecutorRegistryInitiated} event
 * so platforms and domains can contribute executors without modifying
 * a central list.
 *
 * Keep the contract tight: one type string, one execute() method. Phase
 * state, batch cursors, and other continuation details belong in the
 * job payload — call
 * {@see \Siren\Jobs\Core\Interfaces\JobContext::continueAs()} to
 * re-enqueue with a new payload rather than dispatching tasks yourself.
 * A subsequent throw discards any pending continuation and marks the
 * job failed. Framework owns all task-strategy plumbing.
 */
interface JobExecutor
{
    /**
     * Stable identifier matching {@see Job::getType()}. Used to route
     * task invocations back to the executor that handles them. Must be
     * unique across all registered executors.
     *
     * Static so the registry can register executors by class-string
     * without instantiating them.
     */
    public static function getType(): string;

    /**
     * FQCN of the access-policy marker class that gates read access to
     * this executor's jobs. The generic GET /jobs/{jobId} polling
     * endpoint resolves the executor by job type, calls this, and runs
     * an {@see \PHPNomad\Auth\Enums\ActionTypes::Read} check against
     * the returned class — so a user authorized for recipe imports can
     * only see recipe-import jobs, etc.
     *
     * Examples: {@see \Siren\Recipes\Core\Models\RecipeAccess},
     * {@see \Siren\Utilities\Core\Models\UtilitiesAccess}.
     *
     * Static for the same reason as {@see getType()} — the polling
     * middleware resolves the class without instantiating the executor.
     *
     * @return class-string
     */
    public static function getAccessClass(): string;

    /**
     * Execute one pass of the job.
     *
     *  - Call $context->updateProgress() as work is completed.
     *  - Call $context->mergeResult() to accumulate terminal output.
     *  - Call $context->continueAs($payload) to re-run with a new
     *    payload; framework re-dispatches after you return. Throwing
     *    after continueAs discards the pending payload and marks the
     *    job failed — continuations are not retried.
     *  - Return normally (without continueAs) to mark the job complete.
     *  - Throw any \Throwable to mark the job failed; the message
     *    lands in Job::errorMessage.
     *  - An executor that also implements {@see RetriesFailedJobs} may
     *    throw {@see \Siren\Jobs\Core\Exceptions\RetryableJobException}
     *    for a failure that may clear, and the job is tried again later
     *    with the same payload.
     */
    public function execute(Job $job, JobContext $context): void;
}
