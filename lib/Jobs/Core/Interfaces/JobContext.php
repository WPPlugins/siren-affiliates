<?php

namespace Siren\Jobs\Core\Interfaces;

/**
 * The runtime surface a {@see JobExecutor} uses to report state during
 * execute(). Executors should prefer these methods over touching the
 * job datastore directly — the context owns throttled flushing,
 * result-map merging, and framework-driven re-enqueueing so individual
 * executors stay small.
 *
 * Framework contract:
 *  - updateProgress() takes one structured progress map. The framework
 *    extracts `total`, `processed`, and `failed` keys into first-class
 *    counter columns so list screens can render a progress bar without
 *    parsing JSON; anything else is kept as-is in the stored progress
 *    map for per-type detail views (e.g. recipe-import stanza counts).
 *    Writes are throttled by default and forced on terminal boundaries.
 *  - mergeResult() shallow-merges top-level keys into Job::result.
 *    Per-key merging strategy (append to list vs replace) is the
 *    executor's concern; the framework just stores what you give it.
 *  - continueAs() records a follow-up payload. When execute() returns
 *    normally, the framework re-dispatches the job with the stored
 *    payload instead of marking complete. Calling twice in one pass
 *    overwrites the first payload and logs a warning so the double
 *    call is diagnosable.
 *  - waitAs() records a follow-up payload too, but the framework keeps
 *    the job open without running it again. Something outside the job,
 *    such as a listener that hears what the job waits for, runs it
 *    again with a {@see \Siren\Jobs\Core\Tasks\JobTask}.
 */
interface JobContext
{
    /**
     * Reserved top-level keys. The framework reads these off the
     * progress map on each updateProgress() call and copies them into
     * Job::totalItems / Job::processedItems / Job::failedItems. Any
     * other key is opaque to the framework and lives only in the
     * stored progress JSON.
     */
    public const KEY_TOTAL = 'total';
    public const KEY_PROCESSED = 'processed';
    public const KEY_FAILED = 'failed';

    /**
     * Push one progress snapshot. The map is the single source of
     * truth for progress state on this job: the executor computes it,
     * the framework writes it, and the counter columns are
     * denormalisations of the `total`/`processed`/`failed` keys.
     *
     * Writes are throttled; call as often as you like.
     *
     * @param array<string, mixed> $progress
     */
    public function updateProgress(array $progress): void;

    /**
     * Shallow-merge top-level keys into Job::result. Executors that
     * accumulate lists across phases (recipe import's createdEntities
     * by stanza) should read the current map, merge into it, and
     * pass the full replacement here.
     *
     * @param array<string, mixed> $patch
     */
    public function mergeResult(array $patch): void;

    /**
     * Schedule the same job for another run with a new payload. Use
     * for multi-phase jobs: call before returning, and the framework
     * re-dispatches the task after execute() exits normally. Calling
     * twice in one pass overwrites the first payload and logs a
     * warning.
     *
     * @param array<string, mixed> $nextPayload
     */
    public function continueAs(array $nextPayload): void;

    /**
     * Keep the job open with a new payload, and don't run it again now.
     * Use when the next phase waits on something outside the job, such as
     * a merchant's approval or another job finishing: the job stays queued
     * with no task in flight, and whatever learns that the wait is over
     * dispatches a {@see \Siren\Jobs\Core\Tasks\JobTask} for it. Replaces
     * a {@see continueAs()} made in the same pass, and the other way round.
     *
     * @param array<string, mixed> $nextPayload
     */
    public function waitAs(array $nextPayload): void;

    /**
     * Read the in-memory accumulated result map — reflects every
     * mergeResult() call made during the current execute() pass, so
     * executors that merge across multiple batches can see their own
     * partial work before the framework flushes to disk.
     *
     * @return array<string, mixed>
     */
    public function getResult(): array;
}
