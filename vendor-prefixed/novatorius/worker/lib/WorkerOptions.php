<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

/**
 * How a worker process paces itself and when it recycles.
 *
 * A long-lived PHP process accumulates memory it never fully returns, so a
 * durable worker is expected to exit cleanly and be restarted rather than run
 * forever. These bounds are how it decides to hand itself back: reach any one
 * of them and the loop drains its current task and exits 0, leaving the restart
 * to the supervisor or the platform (Railway/systemd/k8s). Zero means "no
 * bound" for that dimension.
 */
final class WorkerOptions
{
    public function __construct(
        /** Seconds to sleep when the lane is idle before polling again. */
        public readonly int $pollInterval = 5,
        /** Recycle after this many claim cycles (0 = unbounded). */
        public readonly int $maxCycles = 0,
        /** Recycle after this many seconds of uptime (0 = unbounded). */
        public readonly int $maxSeconds = 0,
        /** Recycle once resident memory reaches this many MB (0 = unbounded). */
        public readonly int $maxMemoryMb = 0,
        /** Run exactly one claim cycle and exit — for cron-driven or one-shot use. */
        public readonly bool $once = false,
    ) {
    }
}
