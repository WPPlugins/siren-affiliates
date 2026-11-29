<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * What a process does when the dispatcher can't subscribe at `Ready`,
 * because a trigger handler threw while the registry filled.
 *
 * `Ready` fires once per process. A WordPress request and a Cloud web
 * request each boot on their own, so the next request tries again, and a
 * WordPress site must never break because an extension's trigger threw. A
 * Cloud worker boots once and runs for up to an hour, so a failure it
 * carries on from would skip every consumer until it restarts. The shared
 * initializer binds the carry-on answer, and Siren Cloud binds one that
 * stops boot, so a bad deploy fails loudly. Supervisord restarts the worker,
 * and with its defaults (`startsecs` 1, `startretries` 3) marks it FATAL
 * after four starts that each fail inside a second (the first and three
 * retries), so both worker lanes can stay down until a redeploy. The error
 * log is the signal.
 */
interface RuleTriggerBootPolicy
{
    /** Whether a failed subscription is rethrown out of `Ready` once it's logged. */
    public function failedSubscriptionStopsBoot(): bool;
}
