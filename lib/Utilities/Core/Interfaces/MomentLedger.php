<?php

namespace Siren\Utilities\Core\Interfaces;

/**
 * Remembers the moments Siren has announced, so each is announced once.
 *
 * A moment that can come round again, such as a payout marked unpaid and
 * then paid, asks {@see first()} before it raises its event. The key names
 * the moment and who it is for, the way an email job's key names one email:
 * `payout-sent:12:7` is payout 12 sent to collaborator 7.
 *
 * @see \Siren\Utilities\Service\Services\MomentLedgerService
 */
interface MomentLedger
{
    /**
     * Records the moment, and says whether this is the first time it was
     * recorded. Every later call with the same key answers false.
     */
    public function first(string $key): bool;

    /**
     * Records each moment and says which of them were the first. The same
     * answer as asking {@see first()} for each key, with one read for keys
     * already recorded instead of one read for each key.
     *
     * @param list<string> $keys
     * @return list<string> The keys that were recorded for the first time.
     */
    public function firstOf(array $keys): array;

    /**
     * Says which of the moments were recorded already, and records nothing.
     * A fact Siren keeps once, such as a collaborator having been active, is
     * read this way.
     *
     * @param list<string> $keys
     * @return list<string> The keys that were recorded before.
     */
    public function recordedOf(array $keys): array;
}
