<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a program's status is changed via a bulk action.
 *
 * Carries the program ID and the new status so downstream listeners
 * can look up the entity and create activity notes.
 *
 * @see \Siren\Programs\Rest\Service\ProgramBulkAction
 */
class ProgramStatusChanged implements Event
{
    protected int $programId;
    protected string $newStatus;
    protected readonly ?string $previousStatus;
    protected readonly ?int $actorId;

    /**
     * @param int $programId The ID of the program that changed status.
     * @param string $newStatus The new status value that was applied.
     * @param string|null $previousStatus The status it held before, when known.
     */
    public function __construct(int $programId, string $newStatus, ?string $previousStatus = null, ?int $actorId = null)
    {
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
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'program_status_changed';
    }
}
