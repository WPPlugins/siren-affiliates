<?php

namespace Siren\StoreRecords\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * The integrations each connected site last reported as active, kept per
 * Property by Siren Cloud. A site sends its list through
 * `PUT /connect/integrations`, and Cloud reads its own copy from then on. It
 * never asks the site.
 */
interface ReportedIntegrations
{
    /**
     * Replaces a Property's list with the site's latest report.
     *
     * @param list<ReportedIntegration> $integrations
     * @throws DatastoreErrorException
     */
    public function replace(int $propertyId, array $integrations): void;

    /**
     * The Property's last reported list, or null when its site never reported.
     *
     * @return list<ReportedIntegration>|null
     * @throws DatastoreErrorException
     */
    public function forProperty(int $propertyId): ?array;
}
