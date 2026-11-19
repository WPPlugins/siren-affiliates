<?php

namespace Siren\Programs\Core\Models;

/**
 * One save of a program's status, as ProgramSaveService runs it: which
 * program, the status it goes to, what the guard is asked about, which group
 * is held, and the caller's own writes.
 *
 * Every caller builds one and hands it to ProgramSaveService::save(), which
 * owns the order: the program lock, the group lock, the guard, the unit of
 * work, the writes in the platform's order, and ProgramStatusChanged. What
 * differs between callers on purpose is set here, and nothing else does:
 *
 * - of() saves a stored program, which the save holds with ProgramSaveLock.
 *   create() saves a new one, which no other request can name yet, so it
 *   holds no program lock.
 * - withGroupFrom() names the request whose `collaboratorGroupId` the save
 *   binds (UpdateProgram, CreateNewProgram). Without it the save holds the
 *   group the program is bound to now, as a bulk move and a recipe go-live
 *   do. holdingNoGroup() holds none, as a single DELETE and a bulk trash,
 *   restore or delete do.
 * - The guard params are the request's own for a route that saves fields,
 *   and `['status' => <to>]` for a move that saves only the status.
 * - onlyFrom() leaves a program alone unless the guard read that status, as
 *   RecipeDraftGoLive does with `draft`.
 * - unreported() raises no ProgramStatusChanged, for a recipe draft that its
 *   own import takes live. ProgramWentLive still announces it.
 * - withWrites() adds the caller's own writes (fields, ProgramActionEvent and
 *   its settings listeners), which run inside a unit of work the save opens,
 *   and a finish step that runs after the status write. A save with no
 *   writes opens no unit of its own, and its status write runs in
 *   ProgramStatusWriter's.
 * - beforeWrites() adds a step that runs inside the unit before any write on
 *   either platform, such as UpdateProgram's settings snapshot, whose
 *   `status` must be the one read before the save.
 * - commitWhen() names what the writes and the finish step must answer for
 *   the unit to be saved, such as a response below 400. Any other answer
 *   undoes the unit and stops the save: no later status write, no finish
 *   step after refused writes, and no ProgramStatusChanged.
 *
 * Immutable: each with method returns a copy.
 */
final class ProgramSave
{
    /** @var array<string, mixed>|null */
    private ?array $groupParams = null;

    private bool $holdsGroup = true;

    private ?string $requiredFrom = null;

    private bool $reported = true;

    private ?int $actorId = null;

    /** @var (callable(int, ?ProgramStatusRead): mixed)|null */
    private $writes = null;

    /** @var (callable(?int, ?ProgramStatusRead): void)|null */
    private $before = null;

    /** @var (callable(mixed): bool)|null */
    private $commitWhen = null;

    /** @var (callable(int, ?ProgramStatusRead): mixed)|null */
    private $finish = null;

    /**
     * @param array<string, mixed> $guardParams
     * @param (callable(): mixed)|null $insert
     */
    private function __construct(
        private readonly ?int $programId,
        private readonly string $toStatus,
        private readonly array $guardParams,
        private $insert = null
    ) {
    }

    /**
     * A save of a stored program.
     *
     * @param array<string, mixed> $guardParams What ProgramStatusGuard::assertCanSave() is asked about.
     */
    public static function of(int $programId, string $toStatus, array $guardParams): self
    {
        return new self($programId, $toStatus, $guardParams);
    }

    /**
     * A create. `$insert` writes the program row and returns what the
     * datastore's create() returned. The save checks that it is a Program.
     *
     * @param array<string, mixed> $guardParams
     * @param callable(): mixed $insert
     */
    public static function create(string $status, array $guardParams, callable $insert): self
    {
        return new self(null, $status, $guardParams, $insert);
    }

    /**
     * Holds the group the request's `collaboratorGroupId` names, or else the
     * one the program is bound to now.
     *
     * @param array<string, mixed> $params
     */
    public function withGroupFrom(array $params): self
    {
        $copy = clone $this;
        $copy->groupParams = $params;
        $copy->holdsGroup = true;

        return $copy;
    }

    /** Holds no collaborator group. */
    public function holdingNoGroup(): self
    {
        $copy = clone $this;
        $copy->holdsGroup = false;

        return $copy;
    }

    /** Leaves the program alone unless the guard read this status. */
    public function onlyFrom(string $status): self
    {
        $copy = clone $this;
        $copy->requiredFrom = $status;

        return $copy;
    }

    /** Raises no ProgramStatusChanged for this save. */
    public function unreported(): self
    {
        $copy = clone $this;
        $copy->reported = false;

        return $copy;
    }

    public function byActor(?int $actorId): self
    {
        $copy = clone $this;
        $copy->actorId = $actorId;

        return $copy;
    }

    /**
     * The caller's own writes, inside a unit of work the save opens.
     *
     * @param callable(int, ?ProgramStatusRead): mixed $writes Runs before the status write where no unit of work is active, as on WordPress, and after it where one is. For a create it runs after the insert, and before a live program's status is recorded. What it returns is checked by commitWhen().
     * @param (callable(int, ?ProgramStatusRead): mixed)|null $finish Runs after every write, inside the unit and before ProgramStatusChanged. What it returns is checked by commitWhen() and comes back as ProgramSaveOutcome::getResult().
     */
    public function withWrites(callable $writes, ?callable $finish = null): self
    {
        $copy = clone $this;
        $copy->writes = $writes;
        $copy->finish = $finish;

        return $copy;
    }

    /**
     * A step inside the unit before any write, on either platform. It gets
     * the stored program's id and the guard's read, or null and null for a
     * create, which runs it before its insert.
     *
     * @param callable(?int, ?ProgramStatusRead): void $before
     */
    public function beforeWrites(callable $before): self
    {
        $copy = clone $this;
        $copy->before = $before;

        return $copy;
    }

    /**
     * What the writes and the finish step must answer for the unit to be
     * saved. Without it, any answer that does not throw is saved.
     *
     * @param callable(mixed): bool $condition
     */
    public function commitWhen(callable $condition): self
    {
        $copy = clone $this;
        $copy->commitWhen = $condition;

        return $copy;
    }

    /** The stored program, or null for a create. */
    public function getProgramId(): ?int
    {
        return $this->programId;
    }

    public function isCreate(): bool
    {
        return $this->programId === null;
    }

    public function getToStatus(): string
    {
        return $this->toStatus;
    }

    /** @return array<string, mixed> */
    public function getGuardParams(): array
    {
        return $this->guardParams;
    }

    /**
     * The request whose `collaboratorGroupId` names the group to hold, or an
     * empty list when the save holds the group the program is bound to now.
     *
     * @return array<string, mixed>
     */
    public function getGroupParams(): array
    {
        return $this->groupParams ?? [];
    }

    public function holdsGroup(): bool
    {
        return $this->holdsGroup;
    }

    public function getRequiredFrom(): ?string
    {
        return $this->requiredFrom;
    }

    public function isReported(): bool
    {
        return $this->reported;
    }

    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /** @return (callable(): mixed)|null */
    public function getInsert(): ?callable
    {
        return $this->insert;
    }

    /** @return (callable(int, ?ProgramStatusRead): mixed)|null */
    public function getWrites(): ?callable
    {
        return $this->writes;
    }

    /** @return (callable(int, ?ProgramStatusRead): mixed)|null */
    public function getFinish(): ?callable
    {
        return $this->finish;
    }

    /** @return (callable(?int, ?ProgramStatusRead): void)|null */
    public function getBefore(): ?callable
    {
        return $this->before;
    }

    /** @return (callable(mixed): bool)|null */
    public function getCommitWhen(): ?callable
    {
        return $this->commitWhen;
    }
}
