<?php

namespace Siren\Programs\Core\Exceptions;

/**
 * A save asked for a status the program may not move to, such as a program
 * that has gone live back to `draft`. `$from` is null for a new program.
 */
class ProgramStatusNotAllowedException extends \RuntimeException
{
    public function __construct(protected ?string $from, protected string $to, ?\Throwable $previous = null)
    {
        parent::__construct(self::sentence($from, $to), 0, $previous);
    }

    /**
     * A plain sentence for the move, with no raw status values. A route that
     * answers a refused move without throwing this exception says the same.
     */
    public static function sentence(?string $from, string $to): string
    {
        if ($from === null) {
            return 'A new program can only start as active, inactive or a draft.';
        }

        if ($to === 'draft' && in_array($from, ['active', 'inactive', 'deleted'], true)) {
            return "A program that has gone live can't go back to a draft.";
        }

        if (!in_array($to, ['draft', 'active', 'inactive', 'deleted'], true)) {
            return "That isn't a status a program can have.";
        }

        return "This program's status can't be changed to that.";
    }

    public function getFrom(): ?string
    {
        return $this->from;
    }

    public function getTo(): string
    {
        return $this->to;
    }
}
