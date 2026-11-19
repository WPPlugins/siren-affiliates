<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Tasks\Interfaces;


interface IsIdempotent
{
    /**
     * A stable key that represents the same logical work.
     * Must be deterministic across retries/duplicates.
     */
    public function idempotencyKey(): string;

    /**
     * How long to suppress replays (seconds).
     * Choose based on the business side effect.
     */
    public function idempotencyTtlSeconds(): int;
}