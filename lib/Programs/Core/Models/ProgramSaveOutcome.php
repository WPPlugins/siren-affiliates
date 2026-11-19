<?php

namespace Siren\Programs\Core\Models;

/**
 * What ProgramSaveService::save() did with one ProgramSave. Each caller turns
 * it into its own answer: a route into a status code and a context type, a
 * bulk move into its `busy`, `notReady` and `skipped` lists, a recipe go-live
 * into a program result.
 *
 * A kind that a route answers as a context type carries that type's name
 * (PROGRAM_BUSY, GROUP_BUSY, PROGRAM_LOCK_UNREADABLE,
 * GROUP_LOCK_UNREADABLE, PROGRAM_NOT_READY, STATUS_NOT_ALLOWED,
 * PROGRAM_READINESS_UNREADABLE, PROGRAM_STATUS_CHANGED), so a caller that
 * answers that type today keeps the same value. Each caller still answers
 * each kind as it does today, and the editor redesign note's outcome table
 * lists every answer. DeleteProgram, for one, answers
 * PROGRAM_READINESS_UNREADABLE with its own untyped 500 and MISSING with 404.
 * The bulk action keeps its own skip reasons and maps to them.
 *
 * SAVED and STATUS_REPORT_FAILED are the kinds whose writes all stay. The
 * other kinds leave nothing of this save, with three exceptions on
 * WordPress, where nothing undoes a write: an UNDONE answer to the caller's writes keeps the fields and
 * settings those writes made, an UNDONE answer to the finish step also keeps
 * the status, which was written and reported, and a PROGRAM_STATUS_CHANGED
 * after the caller's writes keeps those writes. A failure that throws is not
 * an outcome: save() hands the throw back, after its unit of work is undone,
 * and for a create on WordPress after the unannounced program is deleted.
 *
 * Built only through its named factories.
 */
final class ProgramSaveOutcome
{
    /** The status and the caller's writes were saved. */
    public const SAVED = 'SAVED';

    /** Another request holds the program. */
    public const PROGRAM_BUSY = 'PROGRAM_BUSY';

    /** Another request holds the program's collaborator group. getGroupId() names it. */
    public const GROUP_BUSY = 'GROUP_BUSY';

    /** The program's lock row can't be read or written. The lock logged it with the program id. */
    public const PROGRAM_LOCK_UNREADABLE = 'PROGRAM_LOCK_UNREADABLE';

    /** The group binding or the group's lock row can't be read. Logged once, with the program id and the group id when known. */
    public const GROUP_LOCK_UNREADABLE = 'GROUP_LOCK_UNREADABLE';

    /** The guard found the program not ready. getMissing() lists what it lacks. */
    public const PROGRAM_NOT_READY = 'PROGRAM_NOT_READY';

    /** The rules forbid the move. getFrom() and getTo() name it. */
    public const STATUS_NOT_ALLOWED = 'STATUS_NOT_ALLOWED';

    /** The program is gone. */
    public const MISSING = 'MISSING';

    /** The guard could not read what it needs, and logged it with the program id, or the service could not read the status again after a refusal, and logged that. */
    public const PROGRAM_READINESS_UNREADABLE = 'PROGRAM_READINESS_UNREADABLE';

    /** The stored status moved after the guard read it, so the swap wrote nothing. Not to be read as ProgramStatusChanged, which says a status did move. */
    public const PROGRAM_STATUS_CHANGED = 'PROGRAM_STATUS_CHANGED';

    /** The program holds a status other than ProgramSave::onlyFrom(), by the guard's read or, after a refusal, by a read inside the locks, so nothing was written. */
    public const LEFT_ALONE = 'LEFT_ALONE';

    /** ProgramSave::commitWhen() refused what the writes or the finish step answered, so the unit was undone. getResult() is that answer. */
    public const UNDONE = 'UNDONE';

    /**
     * Every write stays, and a ProgramStatusChanged listener threw a
     * DatastoreErrorException after it with no unit of work open to undo
     * them. getFailure() is that throw, which the service does not log, so
     * each caller logs and answers it as it answers a failed listener today.
     */
    public const STATUS_REPORT_FAILED = 'STATUS_REPORT_FAILED';

    /**
     * @param list<string> $missing
     */
    private function __construct(
        private readonly string $kind,
        private readonly ?int $programId,
        private readonly ?int $groupId = null,
        private readonly array $missing = [],
        private readonly ?string $from = null,
        private readonly ?string $to = null,
        private readonly ?ProgramStatusRead $read = null,
        private readonly mixed $result = null,
        private readonly ?\Throwable $failure = null
    ) {
    }

    public static function saved(?int $programId, ?int $groupId, ?ProgramStatusRead $read, mixed $result): self
    {
        return new self(self::SAVED, $programId, $groupId, [], null, null, $read, $result);
    }

    public static function programBusy(int $programId): self
    {
        return new self(self::PROGRAM_BUSY, $programId);
    }

    public static function groupBusy(?int $programId, int $groupId): self
    {
        return new self(self::GROUP_BUSY, $programId, $groupId);
    }

    public static function programLockUnreadable(int $programId): self
    {
        return new self(self::PROGRAM_LOCK_UNREADABLE, $programId);
    }

    public static function groupLockUnreadable(?int $programId, ?int $groupId): self
    {
        return new self(self::GROUP_LOCK_UNREADABLE, $programId, $groupId);
    }

    /** @param list<string> $missing */
    public static function notReady(?int $programId, ?int $groupId, array $missing): self
    {
        return new self(self::PROGRAM_NOT_READY, $programId, $groupId, $missing);
    }

    public static function notAllowed(?int $programId, ?int $groupId, ?string $from, string $to): self
    {
        return new self(self::STATUS_NOT_ALLOWED, $programId, $groupId, [], $from, $to);
    }

    public static function missing(?int $programId, ?int $groupId): self
    {
        return new self(self::MISSING, $programId, $groupId);
    }

    public static function readinessUnreadable(?int $programId, ?int $groupId): self
    {
        return new self(self::PROGRAM_READINESS_UNREADABLE, $programId, $groupId);
    }

    public static function statusChanged(int $programId, ?int $groupId, ProgramStatusRead $read): self
    {
        return new self(self::PROGRAM_STATUS_CHANGED, $programId, $groupId, [], null, null, $read);
    }

    public static function leftAlone(int $programId, ?int $groupId, ?ProgramStatusRead $read): self
    {
        return new self(self::LEFT_ALONE, $programId, $groupId, [], null, null, $read);
    }

    public static function undone(?int $programId, ?int $groupId, ?ProgramStatusRead $read, mixed $result): self
    {
        return new self(self::UNDONE, $programId, $groupId, [], null, null, $read, $result);
    }

    public static function reportFailed(int $programId, ?int $groupId, ProgramStatusRead $read, mixed $result, \Throwable $failure): self
    {
        return new self(self::STATUS_REPORT_FAILED, $programId, $groupId, [], null, null, $read, $result, $failure);
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function isSaved(): bool
    {
        return $this->kind === self::SAVED;
    }

    /** The program saved, the new one for a create once it is inserted, or null before that. */
    public function getProgramId(): ?int
    {
        return $this->programId;
    }

    /** The collaborator group the save held or tried to hold, or null when it held none. */
    public function getGroupId(): ?int
    {
        return $this->groupId;
    }

    /** @return list<string> */
    public function getMissing(): array
    {
        return $this->missing;
    }

    public function getFrom(): ?string
    {
        return $this->from;
    }

    public function getTo(): ?string
    {
        return $this->to;
    }

    /** What the guard read of a stored program, or null for a create or when the guard never read. */
    public function getRead(): ?ProgramStatusRead
    {
        return $this->read;
    }

    /** What the finish step returned on SAVED or STATUS_REPORT_FAILED, or the refused answer on UNDONE, or null. */
    public function getResult(): mixed
    {
        return $this->result;
    }

    /** The listener's throw on STATUS_REPORT_FAILED, or null. */
    public function getFailure(): ?\Throwable
    {
        return $this->failure;
    }
}
