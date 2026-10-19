<?php

namespace Siren\Core\Interfaces;

/**
 * Marks a queued task, or a job executor, that does Siren engine work.
 *
 * The queue can hold such work, such as a webhook delivery, a distribution
 * completing or an automatic payout. An edition finishes it before it hands
 * the store to the Siren Cloud connector, which has no engine to run it.
 * {@see QueuedEngineWork} counts it.
 *
 * Credit jobs are not marked. Releasing expired holds only frees reservations
 * the site placed for its own checkouts, and a settlement writes the debit
 * for a sale the site already took. Neither holds up the move.
 */
interface EngineTask
{
}
