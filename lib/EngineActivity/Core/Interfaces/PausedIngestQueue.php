<?php

namespace Siren\EngineActivity\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\EngineActivity\Core\Models\PausedIngest;

/**
 * Keeps inbound events while an org's engine is paused, for replay once it resumes.
 *
 * The endpoints that start engine work (event ingest, inbound webhooks, and
 * the storefront visit and order-claim endpoints) ask {@see mustQueue()}
 * before they do any. When it says yes they {@see queue()} the request and
 * answer that it was queued. When the queue refuses, because it is full or
 * the platform keeps no queue, a paused org gets the 429 it always got.
 *
 * Queued events replay oldest first. While an org has events waiting, new
 * events queue behind them even after the engine resumes, so a sale never
 * replays ahead of the visit that referred it.
 *
 * The default binding keeps nothing ({@see \Siren\EngineActivity\Service\Providers\RefusingPausedIngestQueue}),
 * which leaves every platform without a billing relationship as it was.
 *
 * @see EngineGate
 */
interface PausedIngestQueue
{
    /**
     * Whether a new event has to wait: the engine is paused, or earlier events are still waiting.
     */
    public function mustQueue(): bool;

    /**
     * Whether the current org has events waiting to replay.
     *
     * Unlike {@see mustQueue()}, which lets live traffic through when the
     * queue cannot be read, this throws. Work that must not run ahead of a
     * waiting event, such as settling an expired held order that a queued
     * claim may still credit, treats an unreadable queue as a reason to wait.
     *
     * @throws DatastoreErrorException When the queue could not be read.
     */
    public function hasWaiting(): bool;

    /**
     * Whether the queue has room for another event right now.
     *
     * An endpoint asks before it does any work toward queuing, such as
     * settling a visit's opportunity. {@see queue()} can still refuse an
     * event that is too large.
     */
    public function hasRoom(): bool;

    /**
     * Stores an accepted request for replay.
     *
     * @param string $kind One of the {@see PausedIngest} KIND_* values.
     * @param Request $request The request as the endpoint accepted it, after authentication and verification.
     * @param int|null $opportunityId The opportunity the event belongs to, when the endpoint knows or reserved it.
     * @return PausedIngest|null The stored event, or null when it was not stored (the queue is full, the
     *                          request is too large, or the platform keeps no queue).
     */
    public function queue(string $kind, Request $request, ?int $opportunityId = null): ?PausedIngest;

    /**
     * What the current org has waiting.
     *
     * @return array{waiting: int, failed: int, oldestWaiting: string|null}
     */
    public function summary(): array;

    /**
     * Asks for the current org's waiting events to be replayed soon, for
     * example right after a top-up. Does nothing when none are waiting.
     */
    public function requestReplay(): void;
}
