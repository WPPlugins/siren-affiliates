<?php

namespace Siren\EventForwarding\Core\Services;

/**
 * Says whether the Siren events being raised right now came from Siren Cloud.
 *
 * A connected site raises some events again when a Cloud webhook tells it
 * to, so its integrations and custom code hear what Cloud did. Those events
 * must never travel back to Cloud. The code that raises them does it inside
 * {@see raiseFromCloud()}:
 *
 *     $origin->raiseFromCloud(fn() => $events->broadcast($event));
 *
 * Every event broadcast inside the callable, including events that listeners
 * raise in turn, counts as coming from Cloud. The forwarder checks
 * {@see isRaisingFromCloud()} and sends none of them.
 *
 * Only what happens while the callable runs is marked. An event deferred past
 * it, to a queued task, a cron run or a later WordPress hook, is raised after
 * raiseFromCloud() has returned and counts as the site's own, so it would be
 * forwarded. The code that re-raises a Cloud webhook must therefore broadcast
 * the event inside the callable, with every listener running there and then,
 * and must not queue the re-raise for later. The WordPress event strategy
 * broadcasts synchronously, so `$events->broadcast()` inside the callable is
 * enough.
 *
 * Resolve this class from the container, so the code that raises events and
 * the forwarder share one instance.
 */
final class EventOriginContext
{
    /**
     * An event the site's own integrations raised. The wire format sends it
     * as {@see EventWireFormat::ORIGIN_SITE}. It lives here because the free
     * plugin ships this class and not the wire format.
     */
    public const ORIGIN_SITE = 'site';

    /** An event the site raised again because a Cloud webhook told it to. */
    public const ORIGIN_CLOUD = 'cloud';

    /** How many raiseFromCloud() calls are running, so nested calls unwind correctly. */
    private int $cloudDepth = 0;

    /**
     * Runs the callable with every event raised inside it marked as coming
     * from Siren Cloud, and returns what the callable returns.
     *
     * @template T
     * @param callable(): T $raise
     * @return T
     */
    public function raiseFromCloud(callable $raise): mixed
    {
        $this->cloudDepth++;

        try {
            return $raise();
        } finally {
            $this->cloudDepth--;
        }
    }

    /**
     * Whether the events being raised now came from Siren Cloud.
     */
    public function isRaisingFromCloud(): bool
    {
        return $this->cloudDepth > 0;
    }

    /**
     * The wire format origin of the events being raised now:
     * {@see ORIGIN_CLOUD} inside raiseFromCloud(), and {@see ORIGIN_SITE}
     * otherwise.
     */
    public function currentOrigin(): string
    {
        return $this->isRaisingFromCloud() ? self::ORIGIN_CLOUD : self::ORIGIN_SITE;
    }
}
