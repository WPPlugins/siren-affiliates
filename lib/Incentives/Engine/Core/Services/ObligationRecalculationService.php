<?php

namespace Siren\Incentives\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Services\UnsentPayoutService;
use Siren\Incentives\Core\Exceptions\RewardNotRecalculable;
use Siren\Incentives\Core\Interfaces\CanRecalculateReward;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationsRecalculated;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;
use Siren\Obligations\Core\Services\PendingObligationRetirement;
use Siren\Obligations\Core\Services\RewardHolds;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Obligations\Core\Models\TransactionChange;

/**
 * Works a sale's rewards out again after the sale changed, such as after a
 * refund of part of it.
 *
 * An obligation's amount is never changed in place. For each reward on the
 * transaction:
 *
 * - Already rejected, or never made: left alone.
 * - Committed: in a payout that was sent or is being sent (`processing` or
 *   `paid`), or marked complete by hand with no payout, which is how a reward
 *   paid outside Siren is recorded. Left exactly as it is. Nothing is taken
 *   back, and the note on the transaction says the change came after payout.
 * - Otherwise the reward is worked out again from the transaction's lines as
 *   they stand now, with the program's own rules. The obligation is always
 *   rejected and a new one made for the new amount, even when the amount is
 *   the same, so every change leaves the same record. The new one starts in
 *   the same status (a draft stays a draft, an approved reward stays
 *   approved, a reward in a payout that was not sent stays in that payout,
 *   whose total follows, and a reward in the retired `pending` status
 *   becomes approved), with any hold that still applies: a test sale's
 *   hold, and a hold because nobody could tell who bought the sale, are
 *   kept ({@see ObligationHoldReasons::keptOnReplacement()}). A new amount of nothing gets no new obligation, as a sale
 *   worth nothing gets none. A refund only ever lowers a reward: a higher
 *   amount, from settings changed since the sale, is held to the current one.
 *   A reward whose resolver can no longer decide it the way the sale did is
 *   left as it is.
 *
 * Each rejection is recorded as an {@see ObligationSupersession} that names
 * the obligation that replaced it, so either can be found from the other.
 *
 * @see \Siren\Obligations\Core\Events\ObligationsRecalculated
 * @see CanRecalculateReward
 */
class ObligationRecalculationService
{
    /**
     * The statuses of a reward that can still be worked out again. The
     * retired `pending` status is among them: a reward still holding it was
     * never paid unless a payout holds it.
     */
    public const RECALCULABLE_STATUSES = [ObligationStatuses::Draft, ObligationStatuses::Approved, ObligationStatuses::Complete, PendingObligationRetirement::RETIRED];

    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected ProgramDatastore $programs,
        protected ObligationDatastore $obligations,
        protected ObligationSupersessionDatastore $supersessions,
        protected IncentiveStorageService $incentives,
        protected IncentiveResolverStorageService $resolvers,
        protected UnsentPayoutService $unsentPayouts,
        protected ObligationStatusBroadcaster $broadcaster,
        protected RewardHolds $holds,
        protected UnitOfWork $unitOfWork,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Works out every reward on the transaction again.
     *
     * @return ObligationsRecalculated What happened, which has also been broadcast.
     * @throws DatastoreErrorException
     */
    /**
     * @param bool $quietWhenUnchanged Raise nothing when nothing changed, as when a redelivered refund retries the work.
     */
    public function recalculate(Transaction $transaction, TransactionChange $change, bool $quietWhenUnchanged = false): ObligationsRecalculated
    {
        /** @var Conversion[] $conversions */
        $conversions = $this->conversions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()],
        ]);

        $engagements = $this->engagementsOf($conversions);
        $supersessions = [];
        $paid = [];
        $unchanged = [];
        $conversionIds = [];
        $issued = [];
        $rejected = [];

        $this->unitOfWork->run(function () use ($transaction, $change, $conversions, $engagements, &$supersessions, &$paid, &$unchanged, &$conversionIds, &$issued, &$rejected) {
            foreach ($conversions as $conversion) {
                $obligation = $this->obligationOf($conversion);

                if ($obligation === null || $conversion->getStatus() === 'rejected' || !in_array($obligation->getStatus(), self::RECALCULABLE_STATUSES, true)) {
                    continue;
                }

                $conversionIds[$obligation->getId()] = $conversion->getId();

                if ($this->isCommitted($obligation)) {
                    $paid[$obligation->getId()] = (int) $obligation->getPayoutId();
                    continue;
                }

                $engagement = $engagements[$conversion->getEngagementId()] ?? null;
                $recalculated = $engagement === null ? false : $this->rewardFor($conversion, $transaction, $engagement, $engagements);

                if ($recalculated === false) {
                    // The program's reward cannot be worked out again, so it stays.
                    $unchanged[] = $obligation->getId();
                    continue;
                }

                [$value, $currency, $holdReason] = $recalculated;

                // A test sale's reward stays a test reward when a refund
                // replaces it, so the replacement is never paid either. A
                // reward held because nobody could tell who bought the sale
                // stays held, so auto-approve still leaves it to an admin.
                $holdReason = ObligationHoldReasons::stronger(ObligationHoldReasons::keptOnReplacement($obligation->getHoldReason()), $holdReason);

                // A refund only ever lowers a reward. A higher amount comes
                // from settings changed since the sale, not from the refund.
                if ($value > $obligation->getValue() && strtolower($currency ?? $obligation->getAwardType()) === strtolower($obligation->getAwardType())) {
                    $value = $obligation->getValue();
                }

                // Any change to the sale rejects and replaces the reward, even
                // one that comes to the same amount, so every change leaves
                // the same record (Alex, 2026-10-27).
                [$supersession, $replacement] = $this->replace($obligation, $transaction, $change, $value, $currency ?? $obligation->getAwardType(), $holdReason);
                $supersessions[] = $supersession;
                $rejected[$obligation->getId()] = $obligation->getStatus();

                if ($replacement !== null) {
                    $conversionIds[$replacement->getId()] = $conversion->getId();
                    $issued[] = [$replacement, $conversion->getId()];
                }
            }
        });

        // Announced once everything is saved, so the conversion is bound to
        // its new obligation and the notes and webhooks read saved records.
        foreach ($rejected as $obligationId => $previousStatus) {
            $this->broadcaster->broadcastIfChanged($obligationId, ObligationStatuses::Rejected, $previousStatus);
        }

        foreach ($issued as [$replacement, $conversionId]) {
            $this->events->broadcast(new ObligationIssued($replacement, $conversionId));
        }

        $event = new ObligationsRecalculated($transaction, $change, $supersessions, $paid, $unchanged, $conversionIds);

        if (!$quietWhenUnchanged || $event->changedAnything()) {
            $this->events->broadcast($event);
        }

        return $event;
    }

    /**
     * Rejects the obligation and makes its replacement.
     *
     * @return array{0: ObligationSupersession, 1: ?Obligation}
     * @throws DatastoreErrorException
     */
    protected function replace(Obligation $obligation, Transaction $transaction, TransactionChange $change, int $value, string $currency, ?string $holdReason): array
    {
        $previousStatus = $obligation->getStatus();
        $payoutId = null;
        $status = self::currentStatusOf($obligation);

        if ($status === ObligationStatuses::Complete) {
            // Committed rewards never reach here, so this one is in a payout
            // that was not sent, or one that is gone. A gone payout holds
            // nothing, so the replacement waits for the next fulfillment.
            if ($this->unsentPayouts->payoutStateOf($obligation) === UnsentPayoutService::UNSENT) {
                $payoutId = $obligation->getPayoutId();
            } else {
                $status = ObligationStatuses::Approved;
            }
        }

        $this->obligations->update($obligation->getId(), ['status' => ObligationStatuses::Rejected, 'payoutId' => null]);

        $replacement = null;

        if ($value > 0) {
            /** @var Obligation $replacement */
            $replacement = $this->obligations->create([
                'collaboratorId' => $obligation->getCollaboratorId(),
                'status' => $status,
                'awardType' => $currency,
                'value' => $value,
            ] + ($payoutId === null ? [] : ['payoutId' => $payoutId])
              + ($holdReason === null ? [] : ['holdReason' => $holdReason]));
        }

        if ($payoutId !== null) {
            // The payout was not sent, so it carries the new amount, or loses
            // the reward when nothing replaced it.
            $this->unsentPayouts->recompute($payoutId);
        }

        /** @var ObligationSupersession $supersession */
        $supersession = $this->supersessions->create([
            'supersededObligationId' => $obligation->getId(),
            'supersedingObligationId' => $replacement?->getId(),
            'transactionId' => $transaction->getId(),
            'reason' => $change->getReason(),
            'changeReference' => $change->getReference() === null ? null : mb_substr($change->getReference(), 0, ObligationSupersession::CHANGE_REFERENCE_LENGTH),
        ]);

        return [$supersession, $replacement];
    }

    /**
     * The conversion's reward as the transaction stands now.
     *
     * @param array<int, Engagement> $engagements Every engagement the sale credited, by id.
     * @return array{0: int, 1: ?string, 2: ?string}|false The value, its currency, and the hold it asks for. False when it cannot be worked out.
     */
    protected function rewardFor(Conversion $conversion, Transaction $transaction, Engagement $engagement, array $engagements)
    {
        $program = $this->programOf($engagement->getProgramId());

        if ($program === null) {
            return false;
        }

        $incentive = $this->incentives->get($program->getIncentiveType());
        $resolver = $this->resolvers->get($program->getIncentiveResolverType());

        if (!$incentive instanceof CanRecalculateReward || $resolver === null) {
            return false;
        }

        $saleEngagements = array_values(array_filter(
            $engagements,
            fn(Engagement $other) => $other->getProgramId() === $engagement->getProgramId()
        ));

        try {
            $amount = $incentive->recalculateRewardAmount($conversion, $transaction, $resolver, $saleEngagements);
        } catch (RewardNotRecalculable $e) {
            $this->logger->info($e->getMessage());

            return false;
        } finally {
            // Working the reward out may ask to hold it, as a sale in a
            // currency the program does not pay in does. Take the hold either
            // way, so it does not wait for a later reward.
            $holdReason = $this->holds->take($conversion->getId());
        }

        if ($amount === null) {
            return [0, null, null];
        }

        return [max(0, $amount->getValue()), $amount->getCurrency()->getId(), $holdReason];
    }

    /**
     * The status today's code gives the obligation. A reward still in the
     * retired `pending` status is `approved`, or `complete` when a payout
     * holds it, as {@see PendingObligationRetirement} moves them.
     */
    public static function currentStatusOf(Obligation $obligation): string
    {
        if ($obligation->getStatus() !== PendingObligationRetirement::RETIRED) {
            return $obligation->getStatus();
        }

        return (int) $obligation->getPayoutId() > 0 ? ObligationStatuses::Complete : ObligationStatuses::Approved;
    }

    /**
     * Whether the reward is committed: in a payout that was sent or is being
     * sent, or marked complete by hand with no payout.
     *
     * @throws DatastoreErrorException
     */
    protected function isCommitted(Obligation $obligation): bool
    {
        if (self::currentStatusOf($obligation) !== ObligationStatuses::Complete) {
            return false;
        }

        return in_array($this->unsentPayouts->payoutStateOf($obligation), [UnsentPayoutService::NO_PAYOUT, UnsentPayoutService::SENT], true);
    }

    /**
     * Whether a change was already applied to the transaction's rewards: some
     * reward was rejected for it. A redelivered refund then has nothing to redo.
     *
     * @throws DatastoreErrorException
     */
    public function wasApplied(Transaction $transaction, string $changeReference): bool
    {
        return $this->supersessions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()],
            ['column' => 'changeReference', 'operator' => '=', 'value' => mb_substr($changeReference, 0, ObligationSupersession::CHANGE_REFERENCE_LENGTH)],
        ], 1) !== [];
    }

    protected function obligationOf(Conversion $conversion): ?Obligation
    {
        $obligationId = $conversion->getObligationId();

        if ($obligationId === null) {
            return null;
        }

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligations->find($obligationId);

            return $obligation;
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    protected function programOf(int $programId): ?Program
    {
        try {
            /** @var Program $program */
            $program = $this->programs->find($programId);

            return $program;
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    /**
     * @param Conversion[] $conversions
     * @return array<int, Engagement>
     */
    protected function engagementsOf(array $conversions): array
    {
        $engagements = [];

        foreach ($conversions as $conversion) {
            $id = $conversion->getEngagementId();

            if (isset($engagements[$id])) {
                continue;
            }

            try {
                /** @var Engagement $engagement */
                $engagement = $this->engagements->find($id);
                $engagements[$id] = $engagement;
            } catch (RecordNotFoundException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $engagements;
    }
}
