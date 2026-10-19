<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionApproveService;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Approves the conversions of a completed transaction whose program has
 * `autoApprove` turned on.
 *
 * It runs when a transaction completes
 * ({@see \Siren\Conversions\Engine\Core\Listeners\ApproveTransactionConversions}) and
 * when a collaborator is credited for a transaction that is already complete
 * ({@see ManualAttributionService}).
 *
 * A conversion that is already approved is left alone, so running this twice
 * for one transaction is safe. Approving it again would broadcast
 * ConversionApproved a second time, which moves an obligation that was already
 * paid back to pending.
 */
class TransactionConversionAutoApprover
{
    /**
     * The stored status of an approved conversion.
     *
     * @see ConversionApproveService::approveConversions()
     */
    private const APPROVED = 'complete';

    public function __construct(
        protected LoggerStrategy $logger,
        protected IncentiveConfigDatastore $config,
        protected ConversionDatastore $conversions,
        protected ConversionApproveService $approveService,
        protected EngagementDatastore $engagements
    ) {
    }

    /**
     * Approves every auto-approvable conversion on the transaction.
     *
     * @return Conversion[] The conversions that were approved.
     */
    public function approveFor(Transaction $transaction): array
    {
        try {
            /** @var Conversion[] $conversions */
            $conversions = $this->conversions->andWhere([
                ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()]
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $conversions = Arr::filter(
            $conversions,
            fn(Conversion $conversion) => $conversion->getStatus() !== self::APPROVED
        );

        $approvable = $this->getAutoApprovableConversions(array_values($conversions));

        if (empty($approvable)) {
            return [];
        }

        try {
            $this->approveService->approveConversions(...$approvable);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return $approvable;
    }

    /**
     * @param Conversion[] $conversions
     * @return Conversion[]
     */
    protected function getAutoApprovableConversions(array $conversions): array
    {
        if (empty($conversions)) {
            return [];
        }

        try {
            /** @var Engagement[] $engagements */
            $engagements = $this->engagements->findMultiple(Arr::unique(Arr::pluck($conversions, 'engagementId')));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        $result = [];
        foreach ($conversions as $conversion) {
            /** @var ?Engagement $engagement */
            $engagement = Arr::find($engagements, fn(Engagement $engagement) => $engagement->getId() === $conversion->getEngagementId());

            if (!$engagement) {
                continue;
            }

            if ((bool) $this->config->getConfig($engagement->getProgramId(), 'autoApprove')) {
                $result[] = $conversion;
            }
        }

        return $result;
    }
}
