<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Exceptions\CollaboratorGroupBusyException;
use Siren\Programs\Core\Interfaces\CollaboratorGroupSaveLock;
use Siren\Utilities\Service\Services\LockService;

/**
 * Holds a collaborator group through one change with the shared lock table,
 * exactly as LockedProgramSaves holds a program: the key is KEY_PREFIX
 * followed by the group id, a held group is tried ATTEMPTS times
 * WAIT_MICROSECONDS apart before CollaboratorGroupBusyException, the waits
 * are read through `static::` so a test can shorten them, a group this
 * request already holds runs at once, and the lock is released in a
 * `finally`. A failed release is logged, naming `group <id> `, and not
 * thrown.
 *
 * @see LockService
 * @see LockedProgramSaves
 */
class LockedCollaboratorGroupSaves implements CollaboratorGroupSaveLock
{
    /** The lock key is this followed by the group id. */
    public const KEY_PREFIX = 'collaborator-group-save:';

    /** How long the lock lasts, in seconds, should its holder die. */
    public const TTL_SECONDS = 120;

    /** How many times a held group is tried. */
    public const ATTEMPTS = 20;

    /** How long to wait between tries, in microseconds. */
    public const WAIT_MICROSECONDS = 250000;

    /** @var array<int, true> The groups this request holds. */
    protected array $held = [];

    public function __construct(protected LockService $locks, protected LoggerStrategy $logger)
    {
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException When the lock row can't be read or written. Nothing of the work ran.
     */
    public function run(int $groupId, callable $work): mixed
    {
        if (isset($this->held[$groupId])) {
            return $work();
        }

        $token = $this->take($groupId);

        if ($token === null) {
            throw new CollaboratorGroupBusyException(\esc_html(sprintf('Collaborator group %d is busy with another save. Send this one again.', $groupId)), $groupId); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        $this->held[$groupId] = true;

        try {
            return $work();
        } finally {
            unset($this->held[$groupId]);
            $this->let($groupId, $token);
        }
    }

    /**
     * Tries to take the group, waiting between tries.
     *
     * @throws DatastoreErrorException When the lock row can't be read or written.
     */
    protected function take(int $groupId): ?string
    {
        $token = null;

        for ($attempt = 0; $attempt < static::ATTEMPTS && $token === null; $attempt++) {
            $token = $this->locks->acquire(static::KEY_PREFIX . $groupId, static::TTL_SECONDS);

            if ($token === null && $attempt + 1 < static::ATTEMPTS) {
                usleep(static::WAIT_MICROSECONDS);
            }
        }

        return $token;
    }

    /**
     * Gives the group back. A failure is logged and not thrown, since the
     * change is already done and the row expires.
     */
    protected function let(int $groupId, string $token): void
    {
        try {
            $this->locks->release(static::KEY_PREFIX . $groupId, $token);
        } catch (\Throwable $e) {
            $this->logger->error(sprintf('Could not release the save lock on group %d after its change: %s', $groupId, $e->getMessage()), ['exception' => $e]);
        }
    }
}
