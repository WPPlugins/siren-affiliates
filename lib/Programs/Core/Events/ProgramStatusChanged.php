<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a program's status is changed by a bulk action, by the single
 * DELETE that moves it to the trash, or by a PUT that changes the status, such
 * as pausing, resuming, trashing or restoring it. ProgramSaveService raises
 * it for UpdateProgram, ProgramBulkAction and DeleteProgram, inside the
 * program's lock and only for a move that changed the status and stayed. It
 * is never raised for a create or for a recipe draft its import takes live.
 *
 * Carries the program ID and the new status so downstream listeners
 * can look up the entity and create activity notes. It also says whether the
 * program had gone live before this change, from the guard's read. A program
 * that never went live was never announced, so
 * DispatchProgramStatusChangedWebhook sends nothing for it. A draft taken
 * live is announced by ProgramWentLive instead.
 *
 * @see \Siren\Programs\Service\Services\ProgramSaveService
 * @see \Siren\Programs\Rest\Service\ProgramBulkAction
 * @see \Siren\Programs\Rest\Service\DeleteProgram
 * @see \Siren\Programs\Rest\Service\UpdateProgram
 */
class ProgramStatusChanged implements Event
{
    protected int $programId;
    protected string $newStatus;
    protected readonly ?string $previousStatus;
    protected readonly ?int $actorId;
    protected readonly bool $wentLive;

    /**
     * @param int $programId The ID of the program that changed status.
     * @param string $newStatus The new status value that was applied.
     * @param string|null $previousStatus The status it held before, when known.
     * @param bool $wentLive Whether the program had gone live before this change. True when the caller can't tell.
     */
    public function __construct(int $programId, string $newStatus, ?string $previousStatus = null, ?int $actorId = null, bool $wentLive = true)
    {
        $this->wentLive = $wentLive;
        $this->actorId = $actorId;
        $this->programId = $programId;
        $this->newStatus = $newStatus;
        $this->previousStatus = $previousStatus;
    }

    /**
     * Returns the ID of the program that changed status.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        return $this->programId;
    }

    /**
     * Returns the new status value.
     *
     * @return string
     */
    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    /**
     * Returns the status before the change, or null when it was not known.
     *
     * @return string|null
     */
    public function getPreviousStatus(): ?string
    {
        return $this->previousStatus;
    }

    /**
     * The member who started the change, or null when the engine did.
     * A note names this member, never whoever happens to be signed in.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /**
     * Whether the program had gone live before this change.
     */
    public function wentLive(): bool
    {
        return $this->wentLive;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'program_status_changed';
    }
}
