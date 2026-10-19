<?php

namespace Siren\Utilities\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A portable, database-backed advisory lock.
 *
 * Acquiring a lock is an INSERT of a unique `lockKey`; the table's UNIQUE
 * constraint is the real serializer across concurrent processes. Releasing a
 * lock deletes the row — but only when the caller's `ownerToken` still matches
 * the stored one, a fencing check that stops a slow holder whose TTL lapsed
 * (and whose row was reclaimed by a new owner) from deleting the new owner's
 * lock. The lock is platform-agnostic — it does not depend on any
 * database-engine advisory-lock feature.
 */
final class Lock implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    /**
     * @param int $id
     * @param string $lockKey Unique key identifying the locked resource.
     * @param string $ownerToken Fencing token identifying the current holder.
     * @param DateTime|null $acquiredAt When the lock was acquired.
     * @param DateTime|null $expiresAt When the lock lapses automatically.
     * @param DateTime|null $createdDate
     */
    public function __construct(
        int        $id,
        protected string $lockKey,
        protected string $ownerToken,
        protected ?DateTime $acquiredAt,
        protected ?DateTime $expiresAt,
        ?DateTime  $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getLockKey(): string
    {
        return $this->lockKey;
    }

    /**
     * The fencing token of the current lock holder. release() deletes the row
     * only when the caller presents this exact token.
     *
     * @return string
     */
    public function getOwnerToken(): string
    {
        return $this->ownerToken;
    }

    /**
     * When the lock was acquired.
     *
     * @return DateTime|null
     */
    public function getAcquiredAt(): ?DateTime
    {
        return $this->acquiredAt;
    }

    /**
     * When the lock lapses automatically.
     *
     * @return DateTime|null
     */
    public function getExpiresAt(): ?DateTime
    {
        return $this->expiresAt;
    }
}
