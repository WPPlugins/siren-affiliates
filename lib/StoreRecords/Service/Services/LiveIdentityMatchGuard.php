<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\LiveIdentityMatch;
use Siren\Utilities\Service\Services\LockService;

/**
 * Keeps each match value to one live identity per store, for every kind.
 *
 * A unique index can't do it, because a deleted identity keeps its values.
 * So the check and the write run under a lock on each value the write claims
 * at its store, the same lock rows Siren already takes when it saves a coupon
 * code ({@see \Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases\CollaboratorAliasesDatabaseDatastoreHandler}).
 * Two writers that claim the same value at the same store can't both pass
 * the check.
 *
 * An identity table's database handler runs its creates and updates through
 * this, so every writer is held to the rule.
 */
class LiveIdentityMatchGuard
{
    /** Seconds a lock lives if its holder dies before releasing it. */
    public const LOCK_TTL = 10;

    /** How many times, and how many microseconds apart, a write tries for each lock. */
    protected const LOCK_ATTEMPTS = 40;
    protected const LOCK_WAIT = 25000;

    public function __construct(protected LockService $locks)
    {
    }

    /**
     * Runs the write when no other live identity at the store holds a value
     * it claims, and refuses it otherwise.
     *
     * @template T
     * @param DatastoreHasCounts $identities The kind's identity handler, counted under the lock.
     * @param callable(): T $write
     * @return T
     * @throws LiveMatchTakenException When another live identity at the store holds a claimed value.
     * @throws DatastoreErrorException When another writer holds a lock throughout, or the write fails.
     */
    public function write(DatastoreHasCounts $identities, LiveIdentityMatch $match, callable $write)
    {
        if (!$match->claimsValues()) {
            return $write();
        }

        $held = [];

        try {
            foreach ($match->lockKeys() as $lockKey) {
                $held[$lockKey] = $this->acquire($lockKey);
            }

            if ($identities->countWhere($match->conflictConditions()) > 0) {
                throw new LiveMatchTakenException(\esc_html($match->describe()));
            }

            return $write();
        } finally {
            foreach (array_reverse($held, true) as $lockKey => $owner) {
                $this->locks->release($lockKey, $owner);
            }
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function acquire(string $lockKey): string
    {
        for ($attempt = 1; $attempt <= static::LOCK_ATTEMPTS; $attempt++) {
            $owner = $this->locks->acquire($lockKey, self::LOCK_TTL);

            if ($owner !== null) {
                return $owner;
            }

            usleep(static::LOCK_WAIT);
        }

        throw new DatastoreErrorException('Another request is saving the same value at this store. Please try again.');
    }
}
