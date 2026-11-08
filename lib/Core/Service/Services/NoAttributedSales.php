<?php

namespace Siren\Core\Service\Services;

use Siren\Core\Interfaces\AttributedSales;

/**
 * Where no analytics exists, no number counts a sale, and no link asks.
 */
class NoAttributedSales implements AttributedSales
{
    public function of(array $saleIds, ?string $currency, ?int $collaboratorId, bool $forRefunds): array
    {
        return [];
    }

    public function counted(array $saleIds, ?string $currency): array
    {
        return [];
    }
}
