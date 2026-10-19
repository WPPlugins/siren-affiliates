<?php

namespace Siren\Mappings\Service\Services;

use Siren\Mappings\Core\Interfaces\ReservedMappingTypes;

/**
 * The default: the mapping routes may write every external type.
 */
class NoReservedMappingTypes implements ReservedMappingTypes
{
    public function reservedExternalTypes(): array
    {
        return [];
    }
}
