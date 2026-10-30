<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired after a program is permanently deleted. Domains that keep rows keyed
 * by the program (its settings, its group membership, its property links)
 * listen for this and remove them, so nothing is left pointing at a program
 * that no longer exists.
 */
final class ProgramDeleted implements Event
{
    public function __construct(
        protected readonly int $programId
    ) {
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    public static function getId(): string
    {
        return 'program_deleted';
    }
}
