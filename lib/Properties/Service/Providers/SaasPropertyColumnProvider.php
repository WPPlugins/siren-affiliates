<?php

namespace Siren\Properties\Service\Providers;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Properties\Core\Interfaces\PropertyColumnProvider;

/**
 * SaaS property-column provider: a nullable `propertyId` + index.
 *
 * Nullable because not all rows are property-anchored (data ingested before a
 * property was resolved, or through a non-property connection) — those stay
 * NULL and are only ever visible in an unrestricted (org-wide) read.
 *
 * @see \Siren\Properties\Core\Interfaces\PropertyColumnProvider
 */
class SaasPropertyColumnProvider implements PropertyColumnProvider
{
    /** @return Column[] */
    public function getColumns(): array
    {
        return [
            new Column('propertyId', 'INT', [11], 'NULL DEFAULT NULL'),
        ];
    }

    /** @return Index[] */
    public function getIndices(): array
    {
        return [
            new Index(['propertyId'], 'propertyIdIndex', 'INDEX'),
        ];
    }
}
