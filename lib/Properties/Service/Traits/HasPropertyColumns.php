<?php

namespace Siren\Properties\Service\Traits;

use Siren\Properties\Core\Interfaces\PropertyColumnProvider;

/**
 * Composition trait for property-anchored tables — those whose rows belong to a
 * property within the org (transactions, engagements, metrics, conversions).
 *
 * Used ALONGSIDE {@see \Siren\Organizations\Service\Traits\HasTenantColumns}: a
 * property-anchored table is also org-scoped. Compose both, e.g.
 * `$this->mergeTenantColumns($this->mergePropertyColumns([...own columns...]))`.
 *
 * The provider decides whether the column appears: SaaS adds `propertyId`,
 * WordPress adds nothing. That column's presence is exactly the marker
 * {@see \Siren\Organizations\Service\Strategies\OrgTenantScopingStrategy} keys
 * property scoping on.
 *
 * @see \Siren\Properties\Core\Interfaces\PropertyColumnProvider
 */
trait HasPropertyColumns
{
    protected PropertyColumnProvider $propertyColumns;

    /**
     * @param \Siren\Vendor\PHPNomad\Database\Factories\Column[] $columns
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Column[]
     */
    protected function mergePropertyColumns(array $columns): array
    {
        return array_merge($this->propertyColumns->getColumns(), $columns);
    }

    /**
     * @param \Siren\Vendor\PHPNomad\Database\Factories\Index[] $indices
     * @return \Siren\Vendor\PHPNomad\Database\Factories\Index[]
     */
    protected function mergePropertyIndices(array $indices): array
    {
        return array_merge($this->propertyColumns->getIndices(), $indices);
    }

    /**
     * Whether this platform gives the table its `propertyId` column, so a
     * key that tells one store's rows from another's includes it.
     */
    protected function carriesProperty(): bool
    {
        return $this->propertyColumns->getColumns() !== [];
    }
}
