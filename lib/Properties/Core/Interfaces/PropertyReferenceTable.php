<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * Marks a table whose `propertyId` column is a REFERENCE to a property (a grant
 * target, an eligibility mapping), not an ORIGIN stamp recording where a row of
 * data came from.
 *
 * The property-scoping engine ({@see \Siren\Organizations\Service\Strategies\OrgTenantScopingStrategy})
 * treats any `propertyId` column as an origin stamp: it auto-filters reads to the
 * viewer's property scope and stamps writes with the ambient write property. That
 * is exactly wrong for mapping tables like `membership_properties` (who may access
 * which property) or `program_properties` (which properties a program runs on) —
 * there the `propertyId` IS the payload, so scoping it by the selected property
 * would filter or overwrite the very rows being managed.
 *
 * A table implementing this marker keeps its `propertyId` column but opts OUT of
 * origin-scoping. Org (tenant) scoping still applies.
 */
interface PropertyReferenceTable
{
}
