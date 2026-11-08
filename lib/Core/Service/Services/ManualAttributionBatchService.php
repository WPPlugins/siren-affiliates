<?php

namespace Siren\Core\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Conversions\Core\Interfaces\ManualAttribution;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Runs the "attribute a batch of transactions to one collaborator" loop shared by
 * the manual-credit REST controllers: resolve each transaction id, hand it to
 * {@see ManualAttribution::attributeTransaction()} with the given conversion
 * type, and count how many were actually credited.
 *
 * The controller used to own this loop inline. Centralizing it keeps the error
 * tolerance identical everywhere and testable in one place, leaving the controller
 * to only read params, resolve the collaborator, and build the response.
 *
 * Error tolerance is the whole point of doing this per-record rather than in one
 * shot: a missing transaction is skipped, and any \Throwable raised inside the
 * attribution chain (e.g. a TypeError from a NULL detail column) is caught, logged,
 * and the remaining transactions still processed — so a partially-valid batch
 * reports the number actually credited instead of unwinding the whole request.
 *
 * @see \Siren\Transactions\Rest\Service\CreditCollaborator
 */
class ManualAttributionBatchService
{
    protected TransactionDatastore $transactions;
    protected ManualAttribution $attributionService;
    protected LoggerStrategy $logger;

    public function __construct(
        TransactionDatastore     $transactions,
        ManualAttribution $attributionService,
        LoggerStrategy           $logger,
        protected ?CurrentMemberId $member = null
    ) {
        $this->transactions = $transactions;
        $this->attributionService = $attributionService;
        $this->logger = $logger;
    }

    /**
     * Attributes each of the given transactions to the collaborator, tolerating
     * per-record failures, and returns the number actually credited.
     *
     * @param array<int|string> $transactionIds Transaction ids to credit.
     * @param Collaborator       $collaborator   The collaborator receiving credit.
     * @param string             $type           The conversion type for each attribution.
     * @return int Number of transactions credited.
     */
    public function attributeAll(array $transactionIds, Collaborator $collaborator, string $type): int
    {
        $affected = 0;

        foreach ($transactionIds as $transactionId) {
            try {
                $transaction = $this->transactions->find((int) $transactionId);

                // Narrows DataModel to Transaction for the attribution service
                // (the datastore's find() is typed to the base DataModel) and
                // guards against an unexpected row shape rather than passing it on.
                if (!$transaction instanceof Transaction) {
                    continue;
                }

                $this->attributionService->attributeTransaction($transaction, $collaborator, $type, $this->member?->get());
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Skip non-existent transactions.
            } catch (\Throwable $e) {
                // LoggerStrategy::logException() takes Exception, so \Error
                // (e.g. a TypeError from a NULL detail column) must be wrapped
                // or the logging line itself would throw.
                $this->logger->logException(
                    $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode(), $e)
                );
                // Continue processing other transactions.
            }
        }

        return $affected;
    }
}
