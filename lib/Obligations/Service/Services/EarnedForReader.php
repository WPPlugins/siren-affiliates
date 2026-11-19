<?php

namespace Siren\Obligations\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Helpers\MoneyMath;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Programs\Core\Earning\EarningAction;
use Siren\Programs\Service\Services\ProgramTermsReader;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Throwable;

/**
 * What earned a reward, in words a collaborator may read: the obligation's
 * `earnedFor` field, which the Cloud portal's rewards list shows in place of
 * the program's name (A164, A177).
 *
 * Answers `{action, rate, orderTotal, currency}`, or null for an obligation
 * with no conversion:
 *
 * - `action`: the `triggerType` column of the obligation's engagement row
 *   (the model doesn't carry it) through
 *   {@see \Siren\Programs\Core\Earning\EarningAction::fromTrigger()}, or
 *   null when the engagement is gone or names no trigger.
 * - `orderTotal` and `currency`: the conversion's sale total, summed as the
 *   obligation's existing `conversionAmount` resolver sums it, in the
 *   obligation's currency. Null for a conversion with no sale.
 * - `rate`: the program's rate today
 *   ({@see \Siren\Programs\Service\Services\ProgramTermsReader::termsFor()},
 *   the A167 rule), sent only when it accounts for this reward's value: a
 *   percent whose share of `orderTotal`, rounded to the minor unit, is the
 *   value; an amount per sale or lead equal to the value; an amount per
 *   product that divides the value exactly. Otherwise null, because an
 *   obligation keeps no copy of the rate it was paid at and the rate may
 *   have changed, been split or been cut by a refund since. A program that
 *   is gone also reads null.
 *
 * Never answers a program's name, description or id. Reads in the current
 * tenant scope, through the caches the other obligation resolvers share.
 *
 * Packet pkt/1075-v2-names-out-api registers it as the `earnedFor`
 * resolver in RegisterExtendedObligationResolvers, for every caller. The
 * engagement's type is read through the tenant-scoped engagement datastore.
 */
class EarnedForReader
{
    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected TransactionDetailDatastore $details,
        protected ProgramTermsReader $terms,
    ) {
    }

    /**
     * @return array{action: string|null, rate: array<string, mixed>|null, orderTotal: int|null, currency: string|null}|null
     */
    public function forObligation(Obligation $obligation): ?array
    {
        try {
            $conversion = $this->conversions->findBy('obligationId', $obligation->getId());
        } catch (RecordNotFoundException|DatastoreErrorException) {
            return null;
        }

        if (!$conversion instanceof Conversion) {
            return null;
        }

        $programId = null;
        $action = null;

        try {
            $engagement = $this->engagements->find($conversion->getEngagementId());

            if ($engagement instanceof Engagement) {
                $programId = $engagement->getProgramId();
                $action = $this->actionOf((int) $engagement->getId());
            }
        } catch (RecordNotFoundException|DatastoreErrorException) {
            // The engagement is gone, so there is no action and no rate.
        }

        $orderTotal = $this->orderTotal($conversion->getTransactionId());

        return [
            'action' => $action,
            'rate' => $programId === null ? null : $this->rateThatAccounts($programId, $obligation, $orderTotal),
            'orderTotal' => $orderTotal,
            'currency' => $orderTotal === null ? null : $obligation->getAwardType(),
        ];
    }

    /** The sale's total as the `conversionAmount` resolver sums it, or null for a conversion with no sale. */
    protected function orderTotal(?int $transactionId): ?int
    {
        if (!$transactionId) {
            return null;
        }

        try {
            $details = $this->details->getDetailsForTransactionId($transactionId);
        } catch (RecordNotFoundException|DatastoreErrorException) {
            $details = [];
        }

        return array_reduce(
            $details,
            fn(int $total, $detail) => MoneyMath::add($total, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())),
            0
        );
    }

    /**
     * The program's current rate, only when it accounts for this reward's
     * value exactly. The obligation keeps no copy of the rate it was paid at.
     *
     * @return array<string, mixed>|null
     */
    protected function rateThatAccounts(int $programId, Obligation $obligation, ?int $orderTotal): ?array
    {
        try {
            $rate = $this->terms->termsFor($programId)['rates'][0] ?? null;
        } catch (Throwable) {
            return null;
        }

        if ($rate === null) {
            return null;
        }

        $value = $obligation->getValue();

        if ($rate['kind'] === 'percent') {
            $percent = $rate['percent'] ?? null;

            return $orderTotal !== null && $percent !== null && (int) round($orderTotal * $percent / 100) === $value ? $rate : null;
        }

        $amount = (int) ($rate['amount'] ?? 0);

        if ($amount <= 0 || ($rate['currency'] ?? null) !== $obligation->getAwardType()) {
            return null;
        }

        if ($rate['basis'] === 'product') {
            return $value > 0 && $value % $amount === 0 ? $rate : null;
        }

        return $amount === $value ? $rate : null;
    }

    /**
     * The action of one engagement the tenant-scoped read has just found.
     * The model doesn't carry the `triggerType` column, so each engagement
     * type this build knows is asked for by a scoped read of that one row.
     * An engagement with a type nobody here knows reads as the chart's
     * "something else", and one with no type, or a table without the column,
     * reads null.
     *
     * @throws DatastoreErrorException
     */
    protected function actionOf(int $engagementId): ?string
    {
        $row = [['column' => 'id', 'operator' => '=', 'value' => $engagementId]];

        try {
            foreach (EarningAction::knownTriggers() as $trigger) {
                if ($this->engagements->andWhere([...$row, ['column' => 'triggerType', 'operator' => '=', 'value' => $trigger]], 1) !== []) {
                    return EarningAction::fromTrigger($trigger)->value;
                }
            }

            if ($this->engagements->andWhere([...$row, ['column' => 'triggerType', 'operator' => '!=', 'value' => '']], 1) !== []) {
                return EarningAction::Other->value;
            }
        } catch (DatastoreErrorException) {
            return null;
        }

        return null;
    }
}
