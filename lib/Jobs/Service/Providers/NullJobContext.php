<?php

namespace Siren\Jobs\Service\Providers;

use Siren\Jobs\Core\Interfaces\JobContext;

/**
 * No-op {@see JobContext} for paths that invoke a JobExecutor or a
 * context-aware RepairAction outside the framework — WP-CLI
 * commands, unit tests, administrative scripts. Every call becomes a
 * no-op so batch-aware executors can still be driven synchronously
 * without continuation, progress, or result persistence.
 *
 * If an executor calls {@see continueAs()} against this context, the
 * payload is silently dropped. Callers who use NullJobContext are
 * opting out of the framework's continuation semantics and accept
 * that the executor must finish in one pass (or bring its own loop).
 */
final class NullJobContext implements JobContext
{
    public function updateProgress(array $progress): void
    {
    }

    public function mergeResult(array $patch): void
    {
    }

    public function continueAs(array $nextPayload): void
    {
    }

    public function waitAs(array $nextPayload): void
    {
    }

    /** @return array<string, mixed> */
    public function getResult(): array
    {
        return [];
    }
}
