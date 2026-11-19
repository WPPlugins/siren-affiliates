<?php

namespace Siren\Programs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A program became `active` or `inactive` for the first time: created live,
 * or a draft that went live through an update, a bulk action or a recipe.
 * Broadcast once per program, after its status is written and its
 * `notYetLive` mark removed.
 *
 * `program.created` is sent on this event, so integrations first hear of a
 * program when it can run.
 */
final class ProgramWentLive implements Event
{
    public function __construct(
        protected readonly int $programId,
        protected readonly string $status,
        protected readonly ?int $actorId = null
    )
    {
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public static function getId(): string
    {
        return 'program_went_live';
    }
}
