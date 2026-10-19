<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * Provides the property-scoping column + index for property-anchored tables,
 * parallel to {@see \Siren\Organizations\Core\Interfaces\TenantColumnProvider}.
 *
 * SaaS returns a nullable `propertyId` column (+ index) so ingested data can be
 * anchored to a property and dashboard reads can filter by it. WordPress is
 * single-property, so the null implementation returns nothing — the column
 * never appears there.
 *
 * @see \Siren\Properties\Service\Providers\SaasPropertyColumnProvider
 * @see \Siren\Properties\Service\Providers\NullPropertyColumnProvider
 */
interface PropertyColumnProvider
{
    /**
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Column[]
     */
    public function getColumns(): array;

    /**
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Index[]
     */
    public function getIndices(): array;
}
