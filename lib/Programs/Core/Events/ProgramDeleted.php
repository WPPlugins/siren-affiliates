<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired after a program is permanently deleted. Domains that keep rows keyed
 * by the program (its settings, its group membership, its property links)
 * listen for this and remove them, so nothing is left pointing at a program
 * that no longer exists.
 *
 * It also says whether the program ever went live, read before the program's
 * rows go, since the `notYetLive` mark is one of them. Integrations never
 * heard of a program that stayed a draft, so DispatchProgramDeletedWebhook
 * sends nothing for one.
 */
final class ProgramDeleted implements Event
{
    public function __construct(
        protected readonly int $programId,
        protected readonly string $name = '',
        protected readonly bool $wentLive = true
    ) {
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    /**
     * The name the program had before it was deleted, or an empty string when
     * the caller could not read it.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Whether the program ever went live. ProgramDatastore::delete() sets it
     * from ProgramNotYetLiveMark before deleting the row. True when the
     * caller could not tell, so integrations still hear of a deletion when
     * the mark can't be read.
     */
    public function wentLive(): bool
    {
        return $this->wentLive;
    }

    public static function getId(): string
    {
        return 'program_deleted';
    }
}
