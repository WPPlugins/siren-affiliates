<?php

namespace Siren\Transactions\Core\Services;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;

class TotalCalculationService
{
    protected CurrencyProviderService $currencyProviderService;

    public function __construct(CurrencyProviderService $currencyProviderService)
    {
        $this->currencyProviderService = $currencyProviderService;
    }
    /**
     * Calculates and returns the total sum of all amounts in the provided details array.
     *
     * @param Amount[] $details An array of Amount instances to sum.
     * @return Amount The total amount in the default currency.
     */
    public function getTotal(array $details): Amount
    {
        return new Amount($this->calculateTotal($details), $this->currencyProviderService->getDefaultCurrency());
    }

    /**
     * @param Amount[] $details
     * @return int
     */
    private function calculateTotal($details): int
    {
        return Arr::reduce($details, function(int $acc, Amount $detail){
            return MoneyMath::add($acc, $detail->getValue());
        }, 0);
    }
}