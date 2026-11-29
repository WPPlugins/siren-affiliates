<?php

namespace Siren\Collaborators\Core\Enums;

/**
 * What one ledger call did for one collaborator at one place.
 *
 * An add answers Added or AlreadyThere, and a removal answers Removed or
 * NotThere. A failure is never an outcome: the call throws, and a caller
 * that goes on past it, such as a bulk action's per-collaborator loop,
 * reports that collaborator as failed.
 */
enum MembershipOutcome: string
{
    /** This call's own insert wrote the row. */
    case Added = 'added';

    /** The row was there before this call, so it wrote nothing. */
    case AlreadyThere = 'already_there';

    /** This call's own delete removed the row. */
    case Removed = 'removed';

    /** There was no row to remove. */
    case NotThere = 'not_there';
}
