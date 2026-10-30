<?php

namespace Siren\Programs\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * Says whether a program can still produce rewards.
 *
 * A program in the trash has status `deleted`. Its row stays so it can be
 * restored, but its tracking must stop crediting until it is. A program that
 * was permanently deleted has no row. Both count as "gone" here.
 *
 * An inactive or draft program is not gone. Those statuses have their own
 * rules elsewhere and this service does not change them.
 */
class ProgramAvailabilityService
{
    /**
     * The status a program has while it sits in the trash.
     */
    public const TRASHED = 'deleted';

    protected ProgramDatastore $programs;

    public function __construct(ProgramDatastore $programs)
    {
        $this->programs = $programs;
    }

    /**
     * True when the program is in the trash or no longer exists.
     *
     * @throws DatastoreErrorException
     */
    public function isGone(int $programId): bool
    {
        try {
            $program = $this->programs->find($programId);
        } catch (RecordNotFoundException $e) {
            return true;
        }

        return !$program instanceof Program || $program->getStatus() === self::TRASHED;
    }
}
