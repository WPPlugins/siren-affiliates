<?php

namespace Siren\Programs\Core\Services;

use Siren\Programs\Core\Interfaces\MoneyDistributorsReader;
use Siren\Programs\Core\Models\MoneyAssumption;

/**
 * The editions without distributors hold none, so none pays money.
 */
final class NoMoneyDistributors implements MoneyDistributorsReader
{
    public function holdsMoneyDistributor(int $collaboratorId, ?MoneyAssumption $without = null): bool
    {
        return false;
    }

    public function distributorPaysMoney(int $distributorId): bool
    {
        return false;
    }

    public function moneyDistributorIds(int $collaboratorId, array $without = []): array
    {
        return [];
    }

    public function directMemberIds(int $distributorId, int $limit, int $afterId = 0): array
    {
        return [];
    }
}
