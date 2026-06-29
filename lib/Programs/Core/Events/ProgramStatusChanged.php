<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a program's status is changed via a bulk action.
 *
 * Carries the program ID and the new status so downstream listeners
 * can look up the entity and create activity notes.
 *
 * @see \Siren\Programs\Service\Rest\ProgramBulkAction
 */
class ProgramStatusChanged implements Event
{
    protected int $programId;
    protected string $newStatus;

    /**
     * @param int $programId The ID of the program that changed status.
     * @param string $newStatus The new status value that was applied.
     */
    public function __construct(int $programId, string $newStatus)
    {
        $this->programId = $programId;
        $this->newStatus = $newStatus;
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
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'program_status_changed';
    }
}
