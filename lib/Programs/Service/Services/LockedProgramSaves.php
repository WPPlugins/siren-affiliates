<?php

namespace Siren\Programs\Service\Services;

use Siren\Core\Support\LoggableThrowable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Utilities\Service\Services\LockService;

/**
 * Holds a program through one save with the shared lock table, as
 * LockedTransactionRefunds holds a transaction through its refund.
 *
 * The key is KEY_PREFIX followed by the program id. It lasts as long as a program save
 * takes, with room to spare, should its holder die. A request that finds the
 * program held tries again a few times, then logs the refusal at info level
 * with the program id and throws ProgramSaveBusyException. The wait is
 * bounded, about five seconds, so a save that overlaps another for a moment
 * goes through rather than answering 409. It reads
 * the waits through `static::`, so a test can shorten them in a subclass.
 * The tries wait on a local lock row inside one request. They are not a
 * retry of an HTTP call or of work that crosses to another system, which
 * belongs on the durable queue, so don't copy this loop around one.
 *
 * It is the same object for the whole request, so a save that already holds
 * the program runs at once. The lock is released in a `finally`, after the
 * work and the unit of work inside it have ended, whether they saved or
 * threw. A failed release is logged, naming `program <id> `, and not thrown,
 * since the save is already done and the row expires. Both lock failures are
 * logged with logException() at error level, so the entry keeps the
 * exception's class and message.
 *
 * @see LockService
 */
class LockedProgramSaves implements ProgramSaveLock
{
    /** The lock key is this followed by the program id. */
    public const KEY_PREFIX = 'program-save:';

    /** How long the lock lasts, in seconds, should its holder die. */
    public const TTL_SECONDS = 120;

    /** How many times a held program is tried. */
    public const ATTEMPTS = 20;

    /** How long to wait between tries, in microseconds. */
    public const WAIT_MICROSECONDS = 250000;

    /** @var array<int, true> The programs this request holds. */
    protected array $held = [];

    public function __construct(protected LockService $locks, protected LoggerStrategy $logger)
    {
    }

    /**
     * @inheritDoc
     * @throws DatastoreErrorException When the lock row can't be read or written. Nothing of the work ran.
     */
    public function run(int $programId, callable $work): mixed
    {
        return $this->runAll([$programId], $work);
    }

    /**
     * @inheritDoc
     */
    public function runAll(array $programIds, callable $work): mixed
    {
        $ids = array_values(array_unique(array_map('intval', $programIds)));
        sort($ids);

        /** @var array<int, string> $taken The tokens of the locks this call took. */
        $taken = [];
        $waited = false;

        try {
            foreach ($ids as $id) {
                if (isset($this->held[$id])) {
                    continue;
                }

                try {
                    $token = $this->take($id, $waited ? 1 : static::ATTEMPTS);
                } catch (DatastoreErrorException $e) {
                    // logException keeps the exception's class, message and place, which a raw object in the context loses.
                    $this->logger->logException($e, sprintf('Could not read or write the save lock on program %d: %s', $id, $e->getMessage()), ['programId' => $id], LoggerLevel::Error);
                    throw $e;
                }

                $waited = true;

                if ($token === null) {
                    // Info, not an error: the other save is still running and the caller is told to send this one again.
                    $this->logger->info(sprintf('Refused a save of program %d because another save still holds it.', $id), ['programId' => $id]);

                    throw new ProgramSaveBusyException(\esc_html(sprintf('Program %d is busy with another save. Send this one again.', $id)), $id); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                }

                $taken[$id] = $token;
                $this->held[$id] = true;
            }

            return $work();
        } finally {
            foreach ($taken as $id => $token) {
                unset($this->held[$id]);
                $this->let($id, $token);
            }
        }
    }

    /**
     * Tries to take one program, waiting between tries.
     *
     * @throws DatastoreErrorException When the lock row can't be read or written.
     */
    protected function take(int $programId, int $attempts): ?string
    {
        $token = null;

        for ($attempt = 0; $attempt < $attempts && $token === null; $attempt++) {
            $token = $this->locks->acquire(static::KEY_PREFIX . $programId, static::TTL_SECONDS);

            if ($token === null && $attempt + 1 < $attempts) {
                usleep(static::WAIT_MICROSECONDS);
            }
        }

        return $token;
    }

    /**
     * Gives a program back. A failure is logged and not thrown, since the save is
     * already done and the row expires.
     */
    protected function let(int $programId, string $token): void
    {
        try {
            $this->locks->release(static::KEY_PREFIX . $programId, $token);
        } catch (\Throwable $e) {
            // The exception carries its own message, so the line names the program and not the message again.
            $this->logger->logException(
                LoggableThrowable::exception($e),
                sprintf('Could not release the save lock on program %d after its save.', $programId),
                LoggableThrowable::context($e, ['programId' => $programId]),
                LoggerLevel::Error
            );
        }
    }
}
