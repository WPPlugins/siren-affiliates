<?php

namespace Siren\Transactions\Core\Services;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Amount;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;

class TransactionTotalService
{
    public function __construct(
        protected TransactionDetailDatastore $transactionDetails,
        protected LoggerStrategy             $loggerStrategy,
        protected TotalCalculationService    $totalCalculationService,
        protected CurrencyProviderService     $currencyProviderService,
    )
    {

    }

    /**
     * Calculates the total amount for a transaction by summing the values of all associated transaction details.
     *
     * @param Transaction $transaction The transaction for which to calculate the total.
     * @return Amount The calculated total amount with currency information.
     */
    public function calculateTransactionTotal(Transaction $transaction): Amount
    {
        try {
            $details = $this->transactionDetails->getDetailsForTransactionId($transaction->getId());
        } catch (DatastoreErrorException $e) {
            $this->loggerStrategy->logException($e);
            $details = [];
        }

        // resolveCurrency never returns null, so a line in a currency nobody
        // registered no longer stops the total, and the line keeps its full definition.
        $amounts = Arr::map($details, fn($detail) => new Amount(
            MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity()),
            $this->currencyProviderService->resolveCurrency($detail->getUnits())
        ));

        return $this->totalCalculationService->getTotal($amounts);
    }
}