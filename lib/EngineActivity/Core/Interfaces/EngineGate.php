<?php

namespace Siren\EngineActivity\Core\Interfaces;

/**
 * May the engine process new inbound activity for the current org?
 *
 * The gate is how usage standing becomes enforcement: an org that exhausted
 * its allowance with overage paused (or its credits drained) stops accepting
 * NEW engine work — inbound webhooks and event ingestion — until the month
 * resets or credits arrive. Everything else (logins, dashboards, existing
 * data) stays available.
 *
 * The default is always-open: self-hosted installs and platforms without a
 * billing relationship have no standing to enforce.
 */
interface EngineGate
{
    /**
     * Asked again before each piece of work, since the answer changes as
     * metered work reports to billing.
     *
     * @phpstan-impure
     */
    public function isOpen(): bool;

    /**
     * Why the gate is closed — safe to show the caller.
     */
    public function closedReason(): string;
}
