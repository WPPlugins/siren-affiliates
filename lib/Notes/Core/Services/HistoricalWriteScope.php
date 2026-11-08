<?php

namespace Siren\Notes\Core\Services;

use Throwable;

/**
 * Marks a stretch of code as writing history, so no activity note is stamped
 * onto it.
 *
 * A note is dated the moment it is written. When a store moves to Siren Cloud
 * or an update back-fills old records, any engine event those writes raise
 * would make every note listener add a note dated today to a record from the
 * past. While a scope is active, {@see NoteCreateService::createNote()}
 * writes nothing, which covers every current and future note listener without
 * a check in each one. Webhooks and notifications are not affected. The scope
 * covers notes only.
 *
 * Migration imports and back-fills should wrap their historical writes, and
 * the broadcasts that follow them, in {@see run()}.
 *
 * Keep it tight. Wrap only the writes that change history. Never wrap a whole
 * upgrade request or a job runner, because a note that other work triggers
 * synchronously during that time would be lost too. That includes work that
 * runs inline inside the scope, such as webhook delivery on Cloud when
 * durable tasks are off. It writes no notes while the scope is active.
 *
 * The container resolves one instance and hands it to every consumer of that
 * container, so all of them see the same count. A second container booted in
 * the same request, such as the one the table-repair job starts, has its own
 * scope and does not see this one. Runs nest, and the scope
 * ends only when the outermost run does, even when the work throws.
 */
class HistoricalWriteScope
{
    /** How many run() calls are in progress. */
    protected int $depth = 0;

    /**
     * Runs the work with the scope active and returns what the work returns.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws Throwable Whatever the work throws, after the scope is restored.
     */
    public function run(callable $work): mixed
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;
        }
    }

    /**
     * Whether a run() is in progress.
     */
    public function isActive(): bool
    {
        return $this->depth > 0;
    }
}
