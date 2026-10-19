<?php

namespace Siren\Properties\Service\Providers;

use Siren\Properties\Core\Interfaces\PropertyColumnProvider;

/**
 * WordPress property-column provider: no property column at all.
 *
 * WordPress is single-property, so property-anchored tables get no `propertyId`
 * column and the property scope never applies there.
 *
 * @see \Siren\Properties\Core\Interfaces\PropertyColumnProvider
 */
class NullPropertyColumnProvider implements PropertyColumnProvider
{
    /** @return \Siren\Vendor\PHPNomad\Database\Factories\Column[] */
    public function getColumns(): array
    {
        return [];
    }

    /** @return \Siren\Vendor\PHPNomad\Database\Factories\Index[] */
    public function getIndices(): array
    {
        return [];
    }
}
