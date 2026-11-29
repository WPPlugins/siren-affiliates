<?php

namespace Siren\Reporting\Core\Interfaces;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * The sales one collaborator brought in, as program summary counts revenue
 * ({@see ProgramSummaryQueries::topCollaborators()}): the lines of each
 * distinct sale that a conversion still crediting them names, in one
 * currency.
 *
 * - A conversion credits them while its status is `pending`, `approved` or
 *   `complete`, through its engagement's collaborator.
 * - A sale counts once however many of their conversions name it.
 * - A test sale, and a sale whose status is `failed` or `cancelled`, never
 *   counts. A sale with no status counts.
 * - A line counts when its `units` is the currency, at `value * quantity`.
 * - The window is the sale's own date (`transactions.dateCreated`), from
 *   `$since` on, or every sale when `$since` is null.
 *
 * It reads the tenant's org only.
 */
interface CollaboratorSalesQueries
{
    /**
     * The total in the currency's smallest unit.
     *
     * @throws DatastoreErrorException
     */
    public function salesTotal(int $collaboratorId, string $currency, ?DateTimeInterface $since = null): int;
}
