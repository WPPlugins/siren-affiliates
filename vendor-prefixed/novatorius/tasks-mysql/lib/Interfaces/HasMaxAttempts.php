<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Interfaces;

/**
 * A task that declares its own retry budget instead of the strategy
 * default. Meant for work whose failures are usually transient infra
 * (GPU OOM, a sidecar restarting) — pair a bigger budget with the runner's
 * exponential backoff to ride out an outage instead of failing
 * permanently minutes into it.
 */
interface HasMaxAttempts
{
    public function maxAttempts(): int;
}
