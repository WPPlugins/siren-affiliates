<?php

namespace Siren\Programs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The buyer of one sale, as the sale rules ask about it.
 *
 * An implementation answers for one sale, reads only when asked, and holds
 * each answer for the request.
 */
interface SaleBuyer
{
    /**
     * Whether this collaborator bought the sale themself.
     *
     * @throws DatastoreErrorException
     */
    public function is(int $collaboratorId): bool;

    /**
     * Whether any collaborator at all bought the sale.
     *
     * @throws DatastoreErrorException
     */
    public function isACollaborator(): bool;
}
