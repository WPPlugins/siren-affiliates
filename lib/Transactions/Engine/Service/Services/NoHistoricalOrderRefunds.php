<?php

namespace Siren\Transactions\Engine\Service\Services;

use Siren\Commerce\Models\OrderRefundHistory;
use Siren\Transactions\Core\Interfaces\HistoricalOrderRefunds;

/** For a platform with no orders Siren can read. It knows no order type, so there is nothing to fill in. */
final class NoHistoricalOrderRefunds implements HistoricalOrderRefunds
{
    public function isReady(): bool
    {
        return true;
    }

    public function orderTypes(): array
    {
        return [];
    }

    public function historyFor(string $orderType, string $orderId): ?OrderRefundHistory
    {
        return null;
    }
}
