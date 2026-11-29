<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Programs\Core\Models\MoneyBefore;
use Siren\Programs\Core\Services\MoneyFlips;

/**
 * The money flip of a status change. Only an approved (`active`) collaborator
 * holds anything, so a change that approves her can turn her answer from no
 * to yes, and a change that takes her out of approved can turn it from yes to
 * no, which releases her claim.
 *
 * A change touches one collaborator and names her, so it uses the answer
 * before and after, inside the request, as the memberships of one collaborator
 * do ({@see MoneyFlips::before()}, {@see MoneyFlips::after()}). The flip names
 * no cause. It names the first money program she holds, else the first money
 * distributor.
 *
 * A change that neither enters nor leaves approved reads nothing. One into
 * approved reads nothing either, since she paid nothing before it. A read or
 * a claim that fails propagates, as it does for a program, distributor or
 * group-binding save, so the caller's unit of work undoes the change and the
 * flip is not lost.
 */
class CollaboratorStatusFlips
{
    /** The one status that holds anything. */
    public const APPROVED = 'active';

    public function __construct(
        protected MoneyFlips $flips
    ) {
    }

    /**
     * Takes the answer before a status write, or null when the change can't
     * move it.
     *
     * @throws DatastoreErrorException
     */
    public function before(int $collaboratorId, ?string $from, string $to): ?MoneyBefore
    {
        if ($from === $to || ($from !== self::APPROVED && $to !== self::APPROVED)) {
            return null;
        }

        if ($from !== self::APPROVED) {
            return MoneyBefore::answers([$collaboratorId => false]);
        }

        return $this->flips->before([$collaboratorId]);
    }

    /**
     * After the status write: raises the flip when she now answers yes, or
     * releases her claim when she now answers no.
     *
     * @throws DatastoreErrorException
     */
    public function after(?MoneyBefore $before): void
    {
        if ($before === null) {
            return;
        }

        $this->flips->after($before);
    }
}
