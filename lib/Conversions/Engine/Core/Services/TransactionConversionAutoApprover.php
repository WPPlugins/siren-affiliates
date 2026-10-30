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
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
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
 * for one transaction is safe. {@see ConversionApproveService} skips approved
 * conversions as well. Filtering them here first also spares the engagement
 * lookup for them.
 *
 * A conversion whose reward the engine held for review is left alone too,
 * such as a reward paid on lines in a currency its program does not pay in
 * ({@see \Siren\Obligations\Core\Enums\ObligationHoldReasons}). An admin
 * approves or rejects it. When the rewards cannot be read, no conversion is
 * approved, so a held reward is never paid by mistake. The next approval
 * action, or the admin, approves the rest.
 */
class TransactionConversionAutoApprover
{
    /**
     * The stored status of an approved conversion.
     *
     * @see ConversionApproveService::approveConversions()
     */
    private const APPROVED = 'complete';

    /**
     * @param ObligationDatastore|null $obligations Reads the rewards a hold may keep from approval. The container always supplies it.
     */
    public function __construct(
        protected LoggerStrategy $logger,
        protected IncentiveConfigDatastore $config,
        protected ConversionDatastore $conversions,
        protected ConversionApproveService $approveService,
        protected EngagementDatastore $engagements,
        protected ?ObligationDatastore $obligations = null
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

        $held = $this->heldConversionIds($conversions);

        if ($held === null) {
            return [];
        }

        $result = [];
        foreach ($conversions as $conversion) {
            /** @var ?Engagement $engagement */
            $engagement = Arr::find($engagements, fn(Engagement $engagement) => $engagement->getId() === $conversion->getEngagementId());

            if (!$engagement || isset($held[$conversion->getId()])) {
                continue;
            }

            if ((bool) $this->config->getConfig($engagement->getProgramId(), 'autoApprove')) {
                $result[] = $conversion;
            }
        }

        return $result;
    }

    /**
     * The conversions whose reward is held for an admin's review, keyed by
     * conversion id, or null when the rewards cannot be read.
     *
     * @param Conversion[] $conversions
     * @return array<int, true>|null
     */
    protected function heldConversionIds(array $conversions): ?array
    {
        if ($this->obligations === null) {
            return [];
        }

        $byObligation = [];

        foreach ($conversions as $conversion) {
            if ($conversion->getObligationId() !== null) {
                $byObligation[$conversion->getObligationId()] = $conversion->getId();
            }
        }

        if ($byObligation === []) {
            return [];
        }

        try {
            /** @var Obligation[] $obligations */
            $obligations = $this->obligations->findMultiple(array_keys($byObligation));
        } catch (DatastoreErrorException $e) {
            // Approving without knowing which rewards are held could pay one
            // that waits for an admin. Approve nothing this time.
            $this->logger->logException($e);

            return null;
        }

        $held = [];

        foreach ($obligations as $obligation) {
            if ($obligation->isHeldForReview()) {
                $held[$byObligation[$obligation->getId()]] = true;
            }
        }

        return $held;
    }
}
