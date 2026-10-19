<?php

namespace Siren\Core\Interfaces;

/**
 * Engine work the store queued and has not finished yet: tasks marked
 * {@see EngineTask}, such as an automatic payout or a distribution
 * completing, and the jobs still running, such as settling the store credit
 * a sale spent.
 *
 * A Siren edition finishes this work before it hands the store to the Siren
 * Cloud connector, which has no engine to finish it.
 */
interface QueuedEngineWork
{
    /**
     * How many pieces of engine work are still queued or running. It may stop
     * counting early, so treat any number above zero as "not yet".
     */
    public function pending(): int;
}
