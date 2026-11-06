<?php

namespace Siren\Core\Services;

/**
 * How far back {@see OccurredAtContext} keeps an event time.
 *
 * Every deployment uses this class as it is, so every path keeps
 * {@see OccurredAtContext::MAX_AGE_DAYS}, and only a transaction and an
 * engagement take the event's time. The sandbox edition binds its own
 * subclass, which widens the window and dates every record by the event only
 * while its history replayer runs.
 */
class OccurredAtBounds
{
    /**
     * The oldest event time kept, in days before now.
     */
    public function maxAgeDays(): int
    {
        return OccurredAtContext::MAX_AGE_DAYS;
    }

    /**
     * Whether every org record written while an event is processed takes the
     * event's time, not only the transaction and the engagement.
     *
     * No, in every deployment: a conversion, a reward and the rest are dated
     * when they are written. The demo history replayer says yes, because a
     * replayed month must read as a month on every screen.
     */
    public function datesEveryRecord(): bool
    {
        return false;
    }
}
