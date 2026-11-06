<?php

namespace Siren\Inbound\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Records a visit that used a one-time check code.
 *
 * The storefront visit route and the event route hand a check code here
 * before any collaborator lookup, so a check code never credits anyone.
 *
 * @see \Siren\Inbound\Core\Models\SiteCheck
 * @see \Siren\Inbound\Service\Services\SiteCheckService
 */
interface SiteCheckVisits
{
    /**
     * Records the visit and opens its test opportunity.
     *
     * @param string $code The check code, with or without a `tracking:` prefix.
     * @param string $via One of the SiteCheck::VIA_ constants.
     * @param string|null $source The storefront source the visit came through, or null.
     * @param string|null $origin The request's Origin header, as the browser sent it.
     * @return int|null The test opportunity's id, or null when the code is unknown, used up or expired.
     * @throws DatastoreErrorException When the visit could not be saved.
     */
    public function recordVisit(string $code, string $via, ?string $source, ?string $origin): ?int;
}
