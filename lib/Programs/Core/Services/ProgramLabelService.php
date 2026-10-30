<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Models\Program;

/**
 * Gives the name to show for a program on another record.
 *
 * Engagements, conversions and obligations outlive the program that produced
 * them. They still have to say which program it was after the program went to
 * the trash, and after it was deleted for good.
 *
 * A program in the trash keeps the real name with a marker. A deleted one has
 * no name left to give, so the answer is null. The screens read a missing
 * name as "the record is gone" and say "Deleted program".
 */
class ProgramLabelService
{
    /**
     * @param Program|null $program The record, or null when it no longer exists.
     * @param int|null $programId The id the other record holds.
     * @return string|null Null when the program no longer exists, or the other record names none.
     */
    public function label(?Program $program, ?int $programId): ?string
    {
        if ($program === null) {
            return null;
        }

        $name = trim((string) $program->getName());
        if ($name === '') {
            $name = sprintf('Program #%d', $program->getId());
        }

        if ($program->getStatus() === ProgramAvailabilityService::TRASHED) {
            return $name . ' (trashed)';
        }

        return $name;
    }
}
