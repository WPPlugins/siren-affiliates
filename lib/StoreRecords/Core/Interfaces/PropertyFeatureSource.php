<?php

namespace Siren\StoreRecords\Core\Interfaces;

/**
 * What the active integrations on each of the org's Properties provide, as
 * {@see \Siren\Extensions\Core\Enums\Features} values such as `coupons`.
 *
 * Each platform binds its own. On WordPress the whole install is one store,
 * Property 0, and the active extensions provide its features. Siren Cloud
 * works them out per Property, from the Property's connected inbound sources
 * and the integrations its connected site reports.
 */
interface PropertyFeatureSource
{
    /**
     * Every Property of the org, each with the features its active
     * integrations provide. A Property with none maps to an empty list.
     *
     * @return array<int, list<string>>
     */
    public function featuresByProperty(): array;
}
