<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Rebuilds the events one rule trigger listens to from what the org's
 * records say happened recently, so an editor can count how many of them a
 * rule's settings would have matched (RB3-B5).
 *
 * A source serves one trigger. It rebuilds each event as the code that
 * raised it would have, one per happening, and reads through tenant-scoped
 * datastores, so it never rebuilds another org's happening. It leaves out
 * what the live trigger never saw, such as test sales and deleted records.
 * It names no consumer.
 */
interface RecentRuleTriggerEvents
{
    /** The rule trigger whose events this rebuilds. */
    public function getTriggerId(): string;

    /**
     * What one happening is called, in the singular for 1 and the plural
     * otherwise, such as "reward" or "rewards".
     */
    public function getNoun(int $count): string;

    /**
     * The happenings since the given time, newest first, at most `$limit`
     * of them. `capped` is true when more happened than were returned.
     *
     * @return array{events: list<Event>, capped: bool}
     * @throws DatastoreErrorException
     */
    public function since(\DateTimeImmutable $since, int $limit): array;
}
