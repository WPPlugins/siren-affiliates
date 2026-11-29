<?php

namespace Siren\Jobs\Service\Services;

/**
 * Whether the job pass running now runs inside a screen's poll, on the
 * request that answers it ({@see \Siren\WordPress\Integration\Services\JobPassHere}).
 * An executor that {@see \Siren\Jobs\Core\Interfaces\RunsWhenPolled} reads
 * it to keep such a pass short, so the poll answers quickly. A pass a
 * worker or Action Scheduler runs is never a polled pass.
 *
 * One instance is shared through the container, so the pass that sets it
 * and the executor that reads it see the same answer.
 */
class PolledPass
{
    private bool $running = false;

    /**
     * Runs the pass as a polled pass.
     *
     * @param callable(): void $pass
     */
    public function run(callable $pass): void
    {
        $outer = $this->running;
        $this->running = true;
        try {
            $pass();
        } finally {
            $this->running = $outer;
        }
    }

    public function isRunning(): bool
    {
        return $this->running;
    }
}
