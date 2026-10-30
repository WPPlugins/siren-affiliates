<?php

namespace Siren\StoreRecords\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * The integrations each store runs, with what each provides, for a screen
 * that asks which integration a record belongs to, such as adding a coupon
 * code a store hasn't sent.
 *
 * A standalone WordPress install is one store, Property 0, running its active
 * extensions. Siren Cloud lists each Property's live and test inbound connections and
 * its connected site's reported integrations.
 */
interface StoreIntegrationSource
{
    /**
     * @return array<int, array{name: string, integrations: list<ReportedIntegration>}> Keyed by Property id.
     * @throws DatastoreErrorException
     */
    public function integrationsByProperty(): array;
}
