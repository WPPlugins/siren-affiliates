<?php

namespace Siren\Incentives\Service\Traits;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Services\TransactionCompilerService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

trait WithProgramTransactionTotalGetter
{
    protected TransactionDetailDatastore          $transactionDetailDatastore;
    protected ProgramTransactionCompilerDatastore $programTransactionCompilerDatastore;
    protected TransactionCompilerService          $programTransactionCompilerService;

    private function getTransactionDetails(Transaction $transaction, array $args = []): array
    {
        try {
            $args[] = ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()];

            $details = $this->transactionDetailDatastore->andWhere($args);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $details = [];
        }

        return $details;
    }

  /**
   * Fetches the transaction details that should be used when calculating the value of this program's total.
   *
   * @return TransactionDetail[] array
   */
  protected function compileTransactionDetails($programId, Transaction $transaction, Conversion $conversion, array $args = []): array
  {
    $transactionDetails = $this->getTransactionDetails($transaction, $args);
    try {
      $transactionCompilers = $this->programTransactionCompilerDatastore->getProgramTransactionCompilers($programId);
      return $this->programTransactionCompilerService->compileTransactionDetailsForProgram($transactionDetails, $transactionCompilers, $programId, $conversion);
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return [];
    }
  }

    protected function getTransactionTotalForProgram(int $programId, Transaction $transaction, Conversion $conversion, array $args = []): int
    {
        return Arr::reduce($this->compileTransactionDetails($programId, $transaction, $conversion, $args), function (int $acc, TransactionDetail $detail) {
            return MoneyMath::add($acc, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity()));
        }, 0);
    }
}