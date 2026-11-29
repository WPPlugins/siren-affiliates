<?php

namespace Siren\Conversions\Engine\Core\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Services\SaleRuleCheck;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Conversions\Core\Interfaces\ProgramGroupLookup;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Finds the engagements a renewal of a sale may pay, from the sale as it
 * stood. Clicks after the sale, and later sales, change nothing.
 *
 * 1. The earners are the engagements whose conversion on the original sale
 *    won ({@see Conversion::hasWon()}). A win worth something has an
 *    obligation. A win worth nothing, such as a free trial's $0 first
 *    payment, has no obligation and is marked on the conversion instead. A
 *    single-winner resolver such as "newest engagement wins" leaves its
 *    losers a conversion with neither. Winning is decided when the sale is
 *    recorded, so what happens to the conversion afterwards doesn't change
 *    it. A refund, or a merchant rejecting the conversion or its
 *    obligation, leaves the win on the conversion, and the collaborator
 *    keeps the subscription. Only a deleted conversion stops earning: the
 *    merchant removed the record, not just its payment.
 * 2. Each earner renews in its own program. Whether that program pays
 *    renewals is decided later, in {@see \Siren\Conversions\Engine\Core\Listeners\RenewConversions}.
 * 3. A program that pays only renewals has no conversion on the sale. An
 *    earner's engagement there counts when it existed when the sale was
 *    recorded, created at or before the original transaction, and only one
 *    per collaborator and program: the newest such engagement.
 * 4. Program groups are decided by the sale, per opportunity. When the
 *    sale's winning program in a group pays renewals, it is the only one in
 *    that group that renews. When it doesn't, or the group had no winner,
 *    one renewal-only program in the group renews, chosen by the group's
 *    order over those sale-time engagements: the newest engagement first
 *    for "newest engagement wins", the oldest first otherwise.
 *
 * Programs outside any group each pay, as they do for a sale.
 */
class RenewalEngagementLocator
{
    /**
     * Conversion statuses that no longer count as earning the sale. A
     * rejected conversion still counts: a refund or a rejection of the
     * sale's commission doesn't take the subscription away.
     */
    public const VOID_STATUSES = ['deleted'];

    public const RENEWAL = 'renewal';
    public const SALE = 'sale';

    /** @var array<int, Program|null> */
    private array $programCache = [];

    /** @var array<int, int|null> programId => groupId */
    private array $groupCache = [];

    public function __construct(
        protected ConversionDatastore $conversions,
        protected EngagementDatastore $engagements,
        protected ProgramDatastore $programs,
        protected ProgramsFromConversionTypeService $conversionTypes,
        protected IncentiveStorageService $incentives,
        protected ProgramGroupLookup $programGroups,
        protected ?SaleRuleCheck $saleRules = null
    ) {
    }

    /**
     * @return Engagement[]
     * @throws DatastoreErrorException
     */
    public function forOriginalTransaction(Transaction $original): array
    {
        $this->programCache = [];
        $this->groupCache = [];

        /** @var Conversion[] $conversions */
        $conversions = $this->conversions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $original->getId()],
        ]);

        if ($conversions === []) {
            return [];
        }

        $engagementIds = [];
        foreach ($conversions as $conversion) {
            $engagementIds[$conversion->getEngagementId()] = true;
        }

        /** @var array<int, Engagement> $byId */
        $byId = [];
        /** @var Engagement[] $found */
        $found = $this->engagements->findMultiple(array_keys($engagementIds));
        foreach ($found as $engagement) {
            $byId[$engagement->getId()] = $engagement;
        }

        // Every program the sale was decided in, per opportunity, won or lost.
        $decided = [];
        // Every program that won the sale, per opportunity.
        $winners = [];
        $earners = [];

        foreach ($conversions as $conversion) {
            $engagement = $byId[$conversion->getEngagementId()] ?? null;

            if ($engagement === null) {
                continue;
            }

            $decided[$engagement->getOpportunityId()][$engagement->getProgramId()] = true;

            if (!in_array($conversion->getStatus(), self::VOID_STATUSES, true) && $conversion->hasWon()) {
                $winners[$engagement->getOpportunityId()][$engagement->getProgramId()] = true;
                $earners[$engagement->getId()] = $engagement;
            }
        }

        if ($earners === []) {
            return [];
        }

        $candidates = $earners;
        $saleTime = $this->createdDateOf($original);

        if ($saleTime === null) {
            return array_values($candidates);
        }

        foreach ($this->saleTimeEngagements($earners, $decided, $saleTime) as $opportunityId => $byProgram) {
            /** @var array<int, array<int, Engagement[]>> $grouped groupId => programId => engagements */
            $grouped = [];

            foreach ($byProgram as $programId => $engagements) {
                $program = $this->program($programId);

                if ($program === null || !$this->paysOnlyRenewals($program)) {
                    continue;
                }

                $groupId = $this->groupOf($programId);

                if ($groupId === null) {
                    foreach ($engagements as $engagement) {
                        $candidates[$engagement->getId()] = $engagement;
                    }
                    continue;
                }

                $grouped[$groupId][$programId] = $engagements;
            }

            foreach ($grouped as $groupId => $programs) {
                if ($this->saleWinnerPaysRenewals($groupId, array_keys($winners[$opportunityId] ?? []))) {
                    continue;
                }

                foreach ($this->firstInGroupOrder($groupId, $programs, $this->leftOutOfRanking($original, $opportunityId, $programs)) as $engagement) {
                    $candidates[$engagement->getId()] = $engagement;
                }
            }
        }

        return array_values($candidates);
    }

    /**
     * Each earner's engagements on the sale's opportunity in programs the
     * sale wasn't decided in, created at or before the sale, the newest one
     * per collaborator and program.
     *
     * @param array<int, Engagement> $earners
     * @param array<int, array<int, bool>> $decided
     * @return array<int, array<int, Engagement[]>> opportunityId => programId => engagements
     * @throws DatastoreErrorException
     */
    protected function saleTimeEngagements(array $earners, array $decided, DateTimeInterface $saleTime): array
    {
        $picked = [];
        $seen = [];

        foreach ($earners as $earner) {
            $key = $earner->getCollaboratorId() . ':' . $earner->getOpportunityId();

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            /** @var Engagement[] $engagements */
            $engagements = $this->engagements->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $earner->getCollaboratorId()],
                ['column' => 'opportunityId', 'operator' => '=', 'value' => $earner->getOpportunityId()],
            ]);

            foreach ($engagements as $engagement) {
                $opportunityId = $engagement->getOpportunityId();
                $programId = $engagement->getProgramId();

                if (isset($decided[$opportunityId][$programId]) || $engagement->getCreatedDate() > $saleTime) {
                    continue;
                }

                $current = $picked[$opportunityId][$programId][$engagement->getCollaboratorId()] ?? null;

                if ($current === null || $this->isNewer($engagement, $current)) {
                    $picked[$opportunityId][$programId][$engagement->getCollaboratorId()] = $engagement;
                }
            }
        }

        return array_map(fn(array $byProgram) => array_map('array_values', $byProgram), $picked);
    }

    /**
     * Whether the program in this group that the sale was decided in pays
     * renewals. It then renews alone in its group.
     *
     * @param int[] $winnerProgramIds
     */
    protected function saleWinnerPaysRenewals(int $groupId, array $winnerProgramIds): bool
    {
        foreach ($winnerProgramIds as $programId) {
            if ($this->groupOf($programId) !== $groupId) {
                continue;
            }

            $program = $this->program($programId);

            if ($program !== null && $this->paysRenewals($program)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The engagements of the program that comes first in the group's order,
     * judged on the sale-time engagements alone. A click a program's sale
     * rules leave out of the renewal cannot earn there, so it ranks
     * nothing, and a program whose every click is left out comes last.
     *
     * @param array<int, Engagement[]> $programs programId => engagements
     * @param array<int, true> $leftOut The ids of the engagements the rules leave out.
     * @return Engagement[]
     */
    protected function firstInGroupOrder(int $groupId, array $programs, array $leftOut = []): array
    {
        $newestFirst = $this->programGroups->newestEngagementWins($groupId);
        $best = null;
        $bestDate = null;

        ksort($programs);

        foreach ($programs as $programId => $engagements) {
            $ranked = array_filter($engagements, static fn(Engagement $engagement): bool => !isset($leftOut[$engagement->getId()]));
            $dates = array_map(fn(Engagement $engagement) => $engagement->getCreatedDate(), $ranked);

            if ($dates === []) {
                continue;
            }

            $date = $newestFirst ? max($dates) : min($dates);

            if ($best === null || ($newestFirst ? $date > $bestDate : $date < $bestDate)) {
                $best = $programId;
                $bestDate = $date;
            }
        }

        if ($best === null && $leftOut !== []) {
            return $this->firstInGroupOrder($groupId, $programs);
        }

        return $best === null ? [] : $programs[$best];
    }

    /**
     * The sale-time engagements the renewal's sale rules leave out, read
     * once for the group's programs.
     *
     * @param array<int, Engagement[]> $programs programId => engagements
     * @return array<int, true>
     */
    protected function leftOutOfRanking(Transaction $original, int $opportunityId, array $programs): array
    {
        if ($this->saleRules === null) {
            return [];
        }

        return $this->saleRules->leftOutOfRenewalRanking(
            $original->getOpportunityId() ?? $opportunityId,
            $original->getId(),
            array_map('array_values', $programs)
        );
    }

    protected function paysRenewals(Program $program): bool
    {
        if (!$this->conversionTypes->isConversionTypeSelected($program, self::RENEWAL)) {
            return false;
        }

        $incentive = $this->incentives->get($program->getIncentiveType());

        return $incentive !== null
            && in_array(self::RENEWAL, $incentive->getConversionTypes(), true)
            && $incentive->shouldRun($program);
    }

    protected function paysOnlyRenewals(Program $program): bool
    {
        return $this->paysRenewals($program) && !$this->conversionTypes->isConversionTypeSelected($program, self::SALE);
    }

    protected function isNewer(Engagement $engagement, Engagement $than): bool
    {
        return $engagement->getCreatedDate() > $than->getCreatedDate()
            || ($engagement->getCreatedDate() == $than->getCreatedDate() && $engagement->getId() > $than->getId());
    }

    protected function createdDateOf(Transaction $transaction): ?DateTimeInterface
    {
        try {
            return $transaction->getCreatedDate();
        } catch (\Error $e) {
            // A transaction built without a date. Only the sale's own
            // engagements renew then.
            return null;
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function program(int $programId): ?Program
    {
        if (!array_key_exists($programId, $this->programCache)) {
            try {
                $program = $this->programs->find($programId);
                $this->programCache[$programId] = $program instanceof Program ? $program : null;
            } catch (RecordNotFoundException $e) {
                $this->programCache[$programId] = null;
            }
        }

        return $this->programCache[$programId];
    }

    protected function groupOf(int $programId): ?int
    {
        if (!array_key_exists($programId, $this->groupCache)) {
            $this->groupCache[$programId] = $this->programGroups->groupIdOf($programId);
        }

        return $this->groupCache[$programId];
    }
}
