<?php

namespace Siren\Utilities\Service\Services;

use DateInterval;
use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastore;
use Siren\Utilities\Core\Models\Lock;

/**
 * A portable, platform-agnostic mutex built on a unique-insert lock row.
 *
 * Acquiring is an INSERT of a row keyed by {@see Lock::getLockKey()}. The
 * table's UNIQUE index is the real serializer: it guarantees at most one live
 * row per key. Two detection layers surface a losing acquire:
 *
 *  1. The datastore's pre-insert unique check throws
 *     {@see DuplicateEntryException} (the common sequential case, where the
 *     existing row is read before the INSERT is attempted).
 *  2. Under true concurrency both callers pass the pre-check and the database
 *     rejects the loser's INSERT with a generic {@see DatastoreErrorException}
 *     whose driver message contains "duplicate". Only that message is treated
 *     as a lost race; any other datastore error is rethrown.
 *
 * No database-engine advisory lock, transaction, or platform-specific primitive
 * is involved, so the same logic runs identically on WordPress and SaaS.
 *
 * Fencing: {@see acquire()} returns a per-acquire owner token that the holder
 * must present to {@see release()}. release() deletes the row only when the
 * stored token still matches, so a slow holder whose TTL lapsed — and whose row
 * was reclaimed by a new owner — cannot delete the new owner's lock.
 *
 * Stale locks (the holder died before releasing) are reclaimed on contention:
 * an expired lock row is deleted and the acquire retried once under a fresh
 * owner token.
 *
 * TTL invariant: callers that guard a multi-step critical section (notably
 * settlement in {@see HoldService::settle()}) MUST pass a $ttlSeconds large
 * enough to outlast the whole section. If the TTL lapses mid-section the row
 * becomes reclaimable and a second caller can acquire concurrently, breaking the
 * serialization. That is tolerable only because settlement's ledger debits are
 * independently idempotent (the `redeem:` key), so a lapsed lock degrades to a
 * redundant pass rather than a double-spend — but the TTL should still be sized
 * to make that case rare.
 */
class LockService
{
    public function __construct(
        protected LockDatastore $locks,
        protected DateFormatterService $dateFormatter
    ) {
    }

    /**
     * Attempt to acquire the lock identified by $lockKey.
     *
     * Inserts a lock row that expires $ttlSeconds from now under a freshly
     * generated owner token. If the key is already held, the existing row is
     * inspected: a stale (past-expiry) lock is deleted and the insert retried
     * once; a live lock means the resource is contended and null is returned.
     *
     * @param string $lockKey  Unique key identifying the locked resource.
     * @param int $ttlSeconds  Lifetime of the lock, after which it is reclaimable.
     * @return string|null The owner token to present to release(), or null when contended.
     * @throws DatastoreErrorException
     */
    public function acquire(string $lockKey, int $ttlSeconds): ?string
    {
        $now = new DateTime();
        $ownerToken = $this->generateOwnerToken();

        try {
            $this->insertLock($lockKey, $ownerToken, $now, $ttlSeconds);

            return $ownerToken;
        } catch (DuplicateEntryException) {
            // Pre-insert unique check: a lock row already exists for this key.
            // Reclaim it only if stale.
        } catch (DatastoreErrorException $e) {
            // True concurrency: our INSERT passed the pre-check but the database
            // UNIQUE index rejected it because another caller's row landed
            // first. We lost the race — back off rather than throw.
            if ($this->isDuplicate($e)) {
                return null;
            }

            throw $e;
        }

        $existing = $this->findLock($lockKey);

        if ($existing === null) {
            // The holder released between our failed insert and this read.
            // Retry once; a fresh duplicate means someone else just took it.
            return $this->retryInsert($lockKey, $ownerToken, $now, $ttlSeconds);
        }

        $expiresAt = $existing->getExpiresAt();
        if ($expiresAt !== null && $expiresAt > $now) {
            // Live lock held by another caller — contended.
            return null;
        }

        // Stale lock (holder died without releasing). Reclaim it under our new
        // owner token.
        try {
            $this->locks->delete($existing->getId());
        } catch (\Throwable) {
            // Another caller may have reclaimed it first; fall through to retry.
        }

        return $this->retryInsert($lockKey, $ownerToken, $now, $ttlSeconds);
    }

    /**
     * Release the lock identified by $lockKey. Idempotent: a no-op when the
     * lock is not held (already released, expired-and-reaped, or never taken).
     *
     * Fencing: the row is deleted only when its stored owner token matches the
     * one passed here, so a slow holder whose TTL lapsed (and whose row was
     * reclaimed by a new owner) does NOT delete the new owner's lock.
     *
     * @param string $lockKey    Unique key identifying the locked resource.
     * @param string $ownerToken The token returned by the acquire() that took the lock.
     * @throws DatastoreErrorException
     */
    public function release(string $lockKey, string $ownerToken): void
    {
        $existing = $this->findLock($lockKey);

        if ($existing === null) {
            return;
        }

        if ($existing->getOwnerToken() !== $ownerToken) {
            // The lock has been reclaimed by a different owner since we took it.
            // It is not ours to release.
            return;
        }

        try {
            $this->locks->delete($existing->getId());
        } catch (\Throwable) {
            // Already gone — releasing is best-effort and idempotent.
        }
    }

    /**
     * Insert a fresh lock row under $ownerToken. Surfaces a duplicate violation
     * (either layer) to the caller so the acquire flow can decide whether to
     * reclaim or back off.
     *
     * @throws DuplicateEntryException
     * @throws DatastoreErrorException
     */
    protected function insertLock(string $lockKey, string $ownerToken, DateTime $now, int $ttlSeconds): void
    {
        $expiresAt = (clone $now)->add(new DateInterval('PT' . max(0, $ttlSeconds) . 'S'));

        /** @phpstan-ignore method.notFound (create() is on the Datastore base interface; the typed datastore interface does not re-declare it) */
        $this->locks->create([
            'lockKey' => $lockKey,
            'ownerToken' => $ownerToken,
            'acquiredAt' => $this->dateFormatter->getDateStringOrNull($now),
            'expiresAt' => $this->dateFormatter->getDateStringOrNull($expiresAt),
        ]);
    }

    /**
     * Retry the insert exactly once after reclaiming a stale lock. A duplicate
     * on the retry — via either detection layer — means another caller won the
     * race; return null.
     *
     * @return string|null The owner token on success, or null when the retry lost the race.
     * @throws DatastoreErrorException
     */
    /**
     * Whether a datastore error is the lock's unique index refusing a second
     * row. The duplicate-entry message can sit anywhere in the exception
     * chain, under a wrapper that does not repeat it.
     */
    protected function isDuplicate(DatastoreErrorException $e): bool
    {
        return DuplicateKeyError::matches($e) || stripos($e->getMessage(), 'duplicate') !== false;
    }

    protected function retryInsert(string $lockKey, string $ownerToken, DateTime $now, int $ttlSeconds): ?string
    {
        try {
            $this->insertLock($lockKey, $ownerToken, $now, $ttlSeconds);

            return $ownerToken;
        } catch (DuplicateEntryException) {
            return null;
        } catch (DatastoreErrorException $e) {
            if ($this->isDuplicate($e)) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Generate a random fencing token for a lock acquisition.
     *
     * @return string A 32-char hex token.
     */
    protected function generateOwnerToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @throws DatastoreErrorException
     */
    /**
     * When the lock on the key runs out, or null when nobody holds it.
     *
     * @throws DatastoreErrorException
     */
    public function expiresAt(string $lockKey): ?DateTime
    {
        return $this->findLock($lockKey)?->getExpiresAt();
    }

    protected function findLock(string $lockKey): ?Lock
    {
        $rows = $this->locks->andWhere([
            ['column' => 'lockKey', 'operator' => '=', 'value' => $lockKey],
        ], 1);

        /** @var Lock|null $row */
        $row = $rows[0] ?? null;

        return $row;
    }
}
