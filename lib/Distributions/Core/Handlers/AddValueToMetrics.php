<?php

namespace Siren\Distributions\Core\Handlers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Exceptions\DistributionScheduleFailed;
use Siren\Distributions\Core\Services\DistributionLocatorService;
use Siren\Distributions\Core\Services\TransactionCompilerService;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

//TODO: THIS AND SUBTRACTVALUEFROMMETRIC ARE BASICALLY IDENTICAL, ONLY DIFFERENCE IS ONE ADDS AND THE OTHER SUBTRACTS.
// NEED TO SOMEHOW REFACTOR TO COMBINE THESE.

/**
 * @extends CanHandle<TransactionCreated>
 */
class AddValueToMetrics implements CanHandle
{
    protected DistributorDatastore $distributors;
    protected TransactionCompilerService $transactionCompiler;
    protected DistributionTransactionCompilerDatastore $distributorTransactionCompilerDatastore;
    protected TransactionDetailDatastore $transactionDetails;
    protected DistributionDatastore $distributions;
    protected LoggerStrategy $logger;
    protected DistributionLocatorService $distributionLocator;

    public function __construct(
        DistributorDatastore                     $datastore,
        TransactionCompilerService               $compiler,
        DistributionTransactionCompilerDatastore $distributorTransactionCompilerDatastore,
        TransactionDetailDatastore               $transactionDetails,
        DistributionDatastore                    $distributions,
        DistributionLocatorService               $distributionLocator,
        LoggerStrategy                           $logger
    )
    {
        $this->logger = $logger;
        $this->distributions = $distributions;
        $this->transactionDetails = $transactionDetails;
        $this->transactionCompiler = $compiler;
        $this->distributors = $datastore;
        $this->distributorTransactionCompilerDatastore = $distributorTransactionCompilerDatastore;
        $this->distributionLocator = $distributionLocator;
    }

    protected function getTransactionDetailTotal(int $distributorId, Transaction $transaction): int
    {
        //TODO: THIS IS RE-USED IN MULTIPLE PLACES. PROBABLY SHOULD REFACTOR TO A SERVICE, OR SOMETHING.
        return Arr::reduce($this->compileTransactionDetails($distributorId, $transaction), function (int $acc, TransactionDetail $detail) {
            $acc += $detail->getValue()->getValue() * $detail->getQuantity();
            return $acc;
        }, 0);
    }

    protected function compileTransactionDetails(int $distributorId, Transaction $transaction): array
    {
        $compilers = $this->distributorTransactionCompilerDatastore->getDistributionTransactionCompilers($distributorId);
        $transactionDetails = $this->transactionDetails->getDetailsForTransactionId($transaction->getId());

        return $this->transactionCompiler->compileTransactionDetailsForDistribution($transactionDetails, $compilers, $distributorId);
    }

    public function handle(Event $event): void
    {
        $distributors = $this->distributors->andWhere([
            ['column' => 'distributionPoolResolver', 'operator' => '=', 'value' => 'revenueSinceLastDistribution']
        ]);

        /**
         * @var Distributor $distributor
         */
        foreach ($distributors as $distributor) {
            $total = $this->getTransactionDetailTotal($distributor->getId(), $event->getTransaction());

            if ($total > 0) {
                try {
                    $distribution = $this->distributionLocator->getOrCreateCurrentDistribution($distributor);
                } catch (DistributionScheduleFailed $e) {
                    $this->logger->logException($e);
                    return;
                }

                try {
                    $this->distributions->update($distribution->getId(), [
                        'value' => $distribution->getValue() + $total,
                    ]);
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }
        }
    }
}
