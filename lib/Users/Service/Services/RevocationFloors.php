<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastore;
use Siren\Users\Core\Models\RevokedSession;

/**
 * A moment before which every token of one kind, for one subject, is refused,
 * without knowing the tokens.
 *
 * The floor lives in the revoked-token list sign-out already keeps, one entry
 * per kind and subject. Its expiry is the floor plus the longest such a token
 * lives, since no token issued before the floor outlives that. So the expiry
 * is all the entry stores, and the list prunes it after.
 *
 * @see OrgSessionFloors
 * @see InviteFloors
 */
abstract class RevocationFloors
{
    public function __construct(
        protected RevokedSessionDatastore $entries,
        protected ?LoggerStrategy $logger = null,
    ) {
    }

    /** The entry prefix for this kind of floor. */
    abstract protected function kind(): string;

    /** The longest a token of this kind lives, in seconds. */
    abstract protected function lifetime(): int;

    /**
     * Refuses every token for the subject issued up to now.
     *
     * @throws DatastoreErrorException
     */
    protected function raiseFor(string $subject): void
    {
        $this->raiseForAt($subject, time());
    }

    /**
     * Refuses every token for the subject issued up to a moment. A floor
     * already above that moment stays where it is.
     *
     * @throws DatastoreErrorException
     */
    protected function raiseForAt(string $subject, int $moment): void
    {
        $key = $this->kind() . ':' . $subject;
        $expiresAt = $moment + $this->lifetime();
        $existing = $this->entry($key);

        if ($existing !== null) {
            if ($existing->getExpiresAt() < $expiresAt) {
                $this->entries->update($existing->getIdentity()['id'], ['expiresAt' => $expiresAt]);
            }

            return;
        }

        try {
            $this->entries->create(['jti' => $key, 'expiresAt' => $expiresAt]);
        } catch (DuplicateEntryException $e) {
            // Raised by a concurrent request in the same moment.
        }
    }

    /**
     * Whether a token issued at $issuedAt for the subject is refused. A failed
     * read refuses nothing, the way the revoked-token list fails open.
     */
    protected function refusesFor(string $subject, int $issuedAt): bool
    {
        try {
            $entry = $this->entry($this->kind() . ':' . $subject);
        } catch (DatastoreErrorException $e) {
            $this->logger?->warning('Revocation floor read failed: ' . $e->getMessage());

            return false;
        }

        return $entry !== null && $issuedAt <= $entry->getExpiresAt() - $this->lifetime();
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function entry(string $key): ?RevokedSession
    {
        try {
            $entry = $this->entries->findBy('jti', $key);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $entry instanceof RevokedSession ? $entry : null;
    }
}
