<?php

namespace Siren\Core\Interfaces;

/**
 * Marks a queued task that does Siren engine work.
 *
 * The queue can hold such work, such as a distribution completing or an
 * automatic payout. When the Siren Cloud connector takes a store over from
 * its edition, it unschedules every task marked this way, because the
 * connector has no engine to run it and Siren Cloud does that work from the
 * copied records.
 *
 * Credit jobs are not marked. A settlement writes the debit for a sale the
 * site already took, so the connector settles it into the edition's ledger
 * before the copy rather than drop it.
 */
interface EngineTask
{
}
