<?php

namespace Siren\Obligations\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Finds the rewards that are earned and wait for their collaborator to be
 * active ({@see \Siren\Obligations\Core\Services\HeldUntilActive}): drafts and
 * approved rewards of people on their way in, among those that meet the
 * other conditions a list asks for.
 *
 * Where the rewards are stored here, one query reads a page, with the
 * collaborators' status in a subquery, so the cost does not grow with how
 * many people are on their way in.
 */
interface HeldUntilActiveRewards
{
    /**
     * The ids of one page of the rewards, in order.
     *
     * @param array<mixed> $conditions Conditions in the shape a datastore takes.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function ids(array $conditions, int $limit, int $offset, string $orderBy, string $order): array;

    /**
     * How many rewards there are in all.
     *
     * @param array<mixed> $conditions Conditions in the shape a datastore takes.
     * @throws DatastoreErrorException
     */
    public function count(array $conditions): int;
}
