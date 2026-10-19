<?php

namespace Siren\Jobs\Core\Interfaces;

use Siren\Jobs\Core\Models\Job;

/**
 * Framework-internal extension of {@see JobContext}. Not part of the
 * executor-facing contract — executors should type-hint JobContext and
 * call only the executor-facing methods. The JobTaskHandler type-hints
 * this richer surface so it can drive the terminal-transition dance
 * (finalFlush, read the pending continuation, hand the current job
 * back) against whatever concrete implementation is registered.
 *
 * Splitting the interfaces keeps two promises at the contract level:
 *  - executors can't accidentally reach into framework mechanics;
 *  - a second JobContext implementation is a straightforward one-file
 *    add, not a patch across handler internals.
 */
interface JobRuntimeContext extends JobContext
{
    /**
     * Force-write the latest-seen progress and the accumulated result
     * map to the datastore. Called by the task handler before every
     * terminal transition (complete, failed) and every continuation so
     * no in-memory state is lost.
     */
    public function finalFlush(): Job;

    /**
     * Read the live job reference the context has been mutating.
     */
    public function getCurrentJob(): Job;

    /**
     * Read the payload recorded by the most recent
     * {@see JobContext::continueAs()} call (null if none). The task
     * handler uses this to decide whether to re-dispatch after
     * execute() returns.
     *
     * @return array<string, mixed>|null
     */
    public function getPendingContinuation(): ?array;

    /**
     * Whether the pending continuation came from
     * {@see JobContext::waitAs()}, so the job stays open without another
     * run until something wakes it.
     */
    public function isWaiting(): bool;
}
