<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when one collaborator record is about to merge into another, inside
 * the merge's unit of work and before anything of the merged record moves.
 * A listener can change what the merged record carries first. A listener
 * that fails throws, and nothing merges.
 */
final class CollaboratorRecordsMerging implements Event
{
    public function __construct(
        protected readonly int $fromId,
        protected readonly int $intoId
    ) {}

    /** The record that merges and is then deleted. */
    public function getFromId(): int
    {
        return $this->fromId;
    }

    /** The record that survives. */
    public function getIntoId(): int
    {
        return $this->intoId;
    }

    public static function getId(): string
    {
        return 'collaborator_records_merging';
    }
}
