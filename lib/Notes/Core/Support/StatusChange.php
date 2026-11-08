<?php

namespace Siren\Notes\Core\Support;

/**
 * A status moving from one value to another, as a note keeps it.
 *
 * A change from a status to the same status is no change, so a listener asks
 * {@see isChange()} before it writes a note.
 */
final class StatusChange
{
    public function __construct(
        private readonly string $newStatus,
        private readonly ?string $previousStatus = null
    ) {
    }

    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    public function getPreviousStatus(): ?string
    {
        return $this->previousStatus;
    }

    /**
     * False only when the status before is known and is the status after.
     */
    public function isChange(): bool
    {
        return $this->previousStatus === null || $this->previousStatus === '' || $this->previousStatus !== $this->newStatus;
    }

    /**
     * The details a note stores: the status before, when known, and after.
     *
     * @return array{newStatus: string, previousStatus?: string}
     */
    public function details(): array
    {
        $details = ['newStatus' => $this->newStatus];

        if ($this->previousStatus !== null && $this->previousStatus !== '') {
            $details = ['previousStatus' => $this->previousStatus] + $details;
        }

        return $details;
    }
}
