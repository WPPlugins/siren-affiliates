<?php

namespace Siren\Fulfillments\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Counts the money that is still owed and tied to a record.
 *
 * "Still owed" means two things. An obligation that has not reached a payout
 * yet (draft or approved) is an obligation somebody expects to be paid. A payout
 * that is not paid (unpaid, processing or failed) is money that has been
 * promised and not sent. Paid payouts and rejected or cancelled obligations
 * are history, not debt, so they are not counted here.
 *
 * Deleting a collaborator, a program or a currency while any of this exists
 * leaves the money with nothing to point at, which is why the delete guards
 * ask this service first.
 */
class OutstandingMoneyService
{
    /**
     * Obligation statuses that have not reached a payout yet.
     */
    public const OPEN_OBLIGATION_STATUSES = [ObligationStatuses::Draft, ObligationStatuses::Approved];

    /**
     * The one payout status that means the money has left.
     */
    public const PAID = 'paid';

    /**
     * How many ids go into one IN (...) query.
     */
    private const CHUNK = 500;

    protected ObligationDatastore $obligations;
    protected PayoutDatastore $payouts;
    protected ConversionDatastore $conversions;
    protected EngagementDatastore $engagements;

    public function __construct(
        ObligationDatastore $obligations,
        PayoutDatastore $payouts,
        ConversionDatastore $conversions,
        EngagementDatastore $engagements
    ) {
        $this->obligations = $obligations;
        $this->payouts = $payouts;
        $this->conversions = $conversions;
        $this->engagements = $engagements;
    }

    /**
     * Obligations for the collaborator that have not reached a payout.
     *
     * @throws DatastoreErrorException
     */
    public function countOpenObligationsForCollaborator(int $collaboratorId): int
    {
        return $this->obligations->countAndWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'status', 'operator' => 'IN', 'value' => self::OPEN_OBLIGATION_STATUSES],
        ]);
    }

    /**
     * Payouts for the collaborator that have not been paid.
     *
     * @throws DatastoreErrorException
     */
    public function countUnpaidPayoutsForCollaborator(int $collaboratorId): int
    {
        return $this->payouts->countAndWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'status', 'operator' => '!=', 'value' => self::PAID],
        ]);
    }

    /**
     * Obligations in the currency that have not reached a payout.
     *
     * @throws DatastoreErrorException
     */
    public function countOpenObligationsForCurrency(string $currency): int
    {
        return $this->obligations->countAndWhere([
            ['column' => 'awardType', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => 'IN', 'value' => self::OPEN_OBLIGATION_STATUSES],
        ]);
    }

    /**
     * Payouts in the currency that have not been paid.
     *
     * @throws DatastoreErrorException
     */
    public function countUnpaidPayoutsForCurrency(string $currency): int
    {
        return $this->payouts->countAndWhere([
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => '!=', 'value' => self::PAID],
        ]);
    }

    /**
     * Money still owed for rewards a program produced.
     *
     * An obligation does not name its program. The path is engagement, then
     * conversion, then obligation, so this walks it in chunks.
     *
     * @return array{openObligations: int, unpaidPayouts: int}
     * @throws DatastoreErrorException
     */
    public function countForProgram(int $programId): array
    {
        $obligations = $this->getObligationsForProgram($programId);

        $open = 0;
        $payoutIds = [];
        foreach ($obligations as $obligation) {
            if (in_array($obligation->getStatus(), self::OPEN_OBLIGATION_STATUSES, true)) {
                $open++;
                continue;
            }

            if ((int) $obligation->getPayoutId() > 0) {
                $payoutIds[(int) $obligation->getPayoutId()] = true;
            }
        }

        return [
            'openObligations' => $open,
            'unpaidPayouts' => $this->countUnpaidAmong(array_keys($payoutIds)),
        ];
    }

    /**
     * Says whether the payout an obligation belongs to still exists.
     *
     * @throws DatastoreErrorException
     */
    public function payoutExists(int $payoutId): bool
    {
        if ($payoutId <= 0) {
            return false;
        }

        try {
            $this->payouts->find($payoutId);

            return true;
        } catch (RecordNotFoundException $e) {
            return false;
        }
    }

    /**
     * @return Obligation[]
     * @throws DatastoreErrorException
     */
    protected function getObligationsForProgram(int $programId): array
    {
        try {
            /** @var Engagement[] $engagements */
            $engagements = $this->engagements->andWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $allEngagementIds = array_values(array_map(fn(Engagement $engagement) => $engagement->getId(), $engagements));

        $obligationIds = [];
        foreach (array_chunk($allEngagementIds, self::CHUNK) as $engagementIds) {
            try {
                /** @var Conversion[] $conversions */
                $conversions = $this->conversions->andWhere([
                    ['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds],
                ]);
            } catch (RecordNotFoundException $e) {
                continue;
            }

            foreach ($conversions as $conversion) {
                if ((int) $conversion->getObligationId() > 0) {
                    $obligationIds[] = (int) $conversion->getObligationId();
                }
            }
        }

        $obligations = [];
        foreach (array_chunk(array_values(array_unique($obligationIds)), self::CHUNK) as $ids) {
            try {
                /** @var Obligation[] $found */
                $found = $this->obligations->andWhere([
                    ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
                ]);
                $obligations = array_merge($obligations, $found);
            } catch (RecordNotFoundException $e) {
                continue;
            }
        }

        return $obligations;
    }

    /**
     * @param int[] $payoutIds
     * @throws DatastoreErrorException
     */
    protected function countUnpaidAmong(array $payoutIds): int
    {
        $count = 0;
        foreach (array_chunk($payoutIds, self::CHUNK) as $ids) {
            $count += $this->payouts->countAndWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
                ['column' => 'status', 'operator' => '!=', 'value' => self::PAID],
            ]);
        }

        return $count;
    }
}
