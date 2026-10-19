<?php

namespace Siren\EngineActivity\Core\Interfaces;

use Siren\EngineActivity\Core\Exceptions\PausedIngestRefusedException;
use Siren\EngineActivity\Core\Models\PausedIngest;

/**
 * An endpoint that can finish the work for an event it queued while the engine was paused.
 *
 * The replay runs in the org the event arrived in, with the property it
 * arrived for, in a worker that has no HTTP request of its own. It does
 * everything the endpoint would have done after its pause check, and skips
 * the checks the endpoint already made when it accepted the event.
 *
 * @see \Siren\EngineActivity\Service\Services\PausedIngestConsumer
 */
interface ReplaysPausedIngests
{
    /**
     * @param PausedIngest $event The waiting event.
     * @throws PausedIngestRefusedException When the event can never be processed, such as a source that
     *                                     was disconnected since. The event is dropped and logged.
     * @throws \Throwable Anything else is treated as a failed attempt and retried later.
     */
    public function replayPausedIngest(PausedIngest $event): void;
}
