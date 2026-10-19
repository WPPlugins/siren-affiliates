<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastore;
use Siren\Users\Core\Interfaces\SessionRevocationList;

/**
 * The durable, authoritative revocation list, backed by the database.
 *
 * A Redis-only blacklist reopens every still-valid revoked token the moment
 * Redis is flushed or crashes — the entries simply vanish and logged-out
 * sessions work again until they expire on their own (up to the refresh
 * token's lifetime). This survives that: the record lives in MySQL, which is
 * already the request's source of truth.
 *
 * An entry only needs to outlive its token, so writes prune anything already
 * past expiry and reads ignore expired rows — the table stays roughly the size
 * of the live revoked set, not the all-time logout count.
 *
 * On a database error this fails open (an unavailable database has already
 * broken the request); the value it adds is closing the Redis-crash gap, which
 * is the common failure, not the rare total-outage one. In front of this,
 * {@see \Siren\SaaS\Services\CachedSessionRevocationList} keeps Redis as a fast
 * path for the hot read.
 *
 * @see SessionRevocationList
 */
class DurableSessionRevocationList implements SessionRevocationList
{
    protected RevokedSessionDatastore $sessions;
    protected ?LoggerStrategy $logger;

    public function __construct(RevokedSessionDatastore $sessions, ?LoggerStrategy $logger = null)
    {
        $this->sessions = $sessions;
        $this->logger = $logger;
    }

    /** @inheritDoc */
    public function blacklist(string $jti, int $expiresAt): void
    {
        if ($expiresAt - time() <= 0) {
            return; // Token already expired — nothing to refuse.
        }

        try {
            $this->pruneExpired();
            $this->sessions->create(['jti' => $jti, 'expiresAt' => $expiresAt]);
        } catch (DuplicateEntryException $e) {
            // Already revoked. Revocation is idempotent, so this is success.
        } catch (DatastoreErrorException $e) {
            if ($this->logger) {
                $this->logger->error('Durable session revocation write failed: ' . $e->getMessage());
            }
        }
    }

    /** @inheritDoc */
    public function isBlacklisted(string $jti): bool
    {
        try {
            return $this->sessions->countAndWhere([
                ['column' => 'jti', 'operator' => '=', 'value' => $jti],
                ['column' => 'expiresAt', 'operator' => '>', 'value' => time()],
            ]) > 0;
        } catch (DatastoreErrorException $e) {
            if ($this->logger) {
                $this->logger->warning('Durable session revocation read failed: ' . $e->getMessage());
            }
            return false;
        }
    }

    /**
     * Drops entries whose tokens have already expired; they can never gate a
     * live token again, so the row is dead weight.
     */
    protected function pruneExpired(): void
    {
        try {
            $this->sessions->deleteWhere([
                ['column' => 'expiresAt', 'operator' => '<=', 'value' => time()],
            ]);
        } catch (DatastoreErrorException $e) {
            if ($this->logger) {
                $this->logger->warning('Durable session revocation prune failed: ' . $e->getMessage());
            }
        }
    }
}
