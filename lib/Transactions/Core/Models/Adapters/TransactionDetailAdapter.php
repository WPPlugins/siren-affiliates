<?php

namespace Siren\Transactions\Core\Models\Adapters;

use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\ModelAdapter;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;
use Siren\Commerce\Models\Currency;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionDetailAdapter implements ModelAdapter
{
    protected DateFormatterService $dateFormatterService;
    protected CurrencyProviderService $currencyProviderService;

    public function __construct(DateFormatterService $dateFormatterService, CurrencyProviderService $currencyProviderService)
    {
        $this->dateFormatterService = $dateFormatterService;
        $this->currencyProviderService = $currencyProviderService;
    }

    /**
     * @param TransactionDetail $model
     * @return array {id: int, transactionId: int, description: string, type: string, name: string, value: int, units: string}
     */
    public function toArray(DataModel $model): array
    {
        return [
            'id' => $model->getId(),
            'transactionId' => $model->getTransactionId(),
            'description' => $model->getDescription(),
            'type' => $model->getType(),
            'name' => $model->getName(),
            'value' => $model->getValue()->getValue(),
            'quantity' => $model->getQuantity(),
            'units' => $model->getValue()->getCurrency()->getId()
        ];
    }

    /**
     * @param $array array {id: int, transactionId: int, description: string, type: string, name: string, value: int, units: string}
     * @return TransactionDetail
     */
    public function toModel(array $array): DataModel
    {
        return new TransactionDetail(
            Arr::get($array, 'id'),
            Arr::get($array, 'transactionId'),
            Arr::get($array, 'name'),
            Arr::get($array, 'description'),
            Arr::get($array, 'type'),
            $this->getAmountFromArray($array),
            Arr::get($array, 'quantity'),
            Arr::get($array, 'units')
        );
    }

    protected function getAmountFromArray(array $array): Amount
    {
        $units = strtoupper(Arr::get($array, 'units', 'USD'));
        $currency = $this->currencyProviderService->getCurrencyFromCode($units);

        if(!$currency){
            $currency = $this->currencyProviderService->getDefaultCurrency();
        }

        // Fallback to USD if no currency is registered (shouldn't happen in production)
        if (!$currency) {
            $currency = new Currency('USD', '$');
        }

        return new Amount((int) Arr::get($array, 'value'), $currency);
    }
}