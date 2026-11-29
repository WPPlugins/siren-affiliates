<?php

namespace Siren\Incentives\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\OwnPurchaseExemption;
use Siren\Customers\Core\Interfaces\OwnPurchases;
use Siren\Customers\Core\Services\UnrecordedSaleCustomers;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\TriggerStrategies\Manual;
use Siren\Incentives\Core\Events\EngagementLeftOutOfSale;
use Siren\Incentives\Core\Events\SaleRulesUnchecked;
use Siren\Incentives\Core\Models\SaleRuleGroupScope;
use Siren\Incentives\Core\Models\SaleRuleVerdict;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Services\RewardHolds;
use Siren\Programs\Core\Interfaces\JudgesEveryConversion;
use Siren\Programs\Core\Interfaces\SaleBuyer;
use Siren\Programs\Core\Interfaces\SaleRule;
use Siren\Programs\Core\Services\SaleRuleSettings;
use Siren\StoreRecords\Core\Support\Rows;
use Throwable;

/**
 * Runs a program's sale rules on the engagements of one sale or renewal,
 * and a distributor's on the awards it counts
 * (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * Each rule that is on asks, for every engagement, whether the sale leaves
 * its collaborator out. The buyer is read only when a rule asks, once for
 * every candidate, and nothing read here outlives the call. A program group
 * judges all its programs at once, so it can rank them without the clicks
 * their rules leave out, and holds those verdicts only while it scores the
 * sale ({@see whileScoringGroup()}).
 *
 * Every engagement is kept when a manager is crediting the sale by hand,
 * when nobody engaged it, and when no rule is on. When the rules or the
 * buyer cannot be read, every engagement is kept too, and the program's
 * rewards on the sale are held for review. A failed read never pays someone
 * a rule would have left out, and never drops anyone without a trace.
 */
class SaleRuleCheck
{
    /** The conversion type of a sale, the one every sale rule judges. */
    public const SALE = 'sale';

    /** What the rules hold while a program group is scored ({@see whileScoringGroup()}). */
    private ?SaleRuleGroupScope $group = null;

    public function __construct(
        protected SaleRuleSettings $settings,
        protected OwnPurchases $ownPurchases,
        protected OwnPurchaseExemption $exemption,
        protected EngagementDatastore $engagements,
        protected RewardHolds $holds,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ?OwnPurchaseMarks $marks = null,
        protected ?TriggerTypeColumn $triggerTypes = null,
        protected ?UnrecordedSaleCustomers $unrecorded = null,
        protected ?LeftOutEngagements $leftOutOfSales = null
    ) {
    }

    /**
     * Decides which of a program's engagements the sale may credit.
     *
     * @param int $opportunityId The sale's opportunity, or a renewal's original one.
     * @param int|null $transactionId The sale, or a renewal's original sale.
     * @param list<Engagement> $engagements The program's engagements on the sale.
     * @param int|null $renewalId The renewal being judged, or null for a sale.
     */
    public function judge(int $programId, int $opportunityId, ?int $transactionId, array $engagements, ?int $renewalId = null): SaleRuleVerdict
    {
        if ($renewalId === null) {
            $held = $this->heldVerdict($programId, $opportunityId, $transactionId, $engagements, false);

            if ($held !== null) {
                return $held;
            }
        }

        return $this->decide($programId, $opportunityId, $transactionId, $engagements, $renewalId, false);
    }

    /**
     * Decides which of a program's engagements a conversion that is not a
     * sale, such as a lead or a custom event, may credit. Only the rules
     * that judge every conversion run ({@see JudgesEveryConversion}). With
     * no sale, the buyer is whoever the opportunity's account belongs to.
     *
     * @param int|null $transactionId The conversion's transaction, if it has one.
     * @param list<Engagement> $engagements The program's engagements on the opportunity.
     */
    public function judgeOtherConversion(int $programId, int $opportunityId, ?int $transactionId, array $engagements): SaleRuleVerdict
    {
        return $this->heldVerdict($programId, $opportunityId, $transactionId, $engagements, true)
            ?? $this->decide($programId, $opportunityId, $transactionId, $engagements, null, true);
    }

    /**
     * @param list<Engagement> $engagements
     * @param bool $everyConversion Whether only the rules that judge every conversion run.
     */
    protected function decide(int $programId, int $opportunityId, ?int $transactionId, array $engagements, ?int $renewalId, bool $everyConversion): SaleRuleVerdict
    {
        if ($engagements === [] || $this->exemption->isActive()) {
            return SaleRuleVerdict::keepAll($engagements);
        }

        try {
            $rules = $this->rulesThatJudge($this->settings->rulesOn(SaleRuleSettings::PROGRAM, $programId), $everyConversion);

            if ($rules === []) {
                if (!$everyConversion) {
                    $this->markOnly($opportunityId, $transactionId, $engagements, $renewalId);
                }

                return SaleRuleVerdict::keepAll($engagements);
            }

            return $this->sortOut($rules, $this->buyerOf($opportunityId, $transactionId, $this->candidatesOf($engagements), $renewalId), $engagements);
        } catch (Throwable $e) {
            $this->logUnchecked($e, $transactionId, $opportunityId, $programId);

            return SaleRuleVerdict::unchecked($engagements);
        }
    }

    /**
     * The rules that run on this conversion: every rule that is on for a
     * sale or a renewal, and only those that judge every conversion for a
     * lead or a custom event.
     *
     * @param list<SaleRule> $rules
     * @return list<SaleRule>
     */
    protected function rulesThatJudge(array $rules, bool $everyConversion): array
    {
        if (!$everyConversion) {
            return $rules;
        }

        return array_values(array_filter($rules, static fn($rule): bool => $rule instanceof JudgesEveryConversion));
    }

    /**
     * Asks each rule about each engagement, and keeps a manager's credit by
     * hand whatever the rules say.
     *
     * @param list<SaleRule> $rules At least one rule that is on.
     * @param list<Engagement> $engagements
     * @throws DatastoreErrorException When the buyer, or the trigger types of those left out, cannot be read.
     */
    protected function sortOut(array $rules, SaleBuyer $buyer, array $engagements): SaleRuleVerdict
    {
        $leaving = [];

        foreach ($engagements as $engagement) {
            foreach ($rules as $rule) {
                if ($rule->leavesOut($buyer, $engagement->getCollaboratorId())) {
                    $leaving[$engagement->getId()] = $rule;
                    continue 2;
                }
            }
        }

        // A manager's credit by hand stands on every sale it reaches,
        // a renewal of the credited sale included.
        foreach ($this->manualAmong(array_keys($leaving)) as $manualId) {
            unset($leaving[$manualId]);
        }

        $kept = [];
        $leftOut = [];

        foreach ($engagements as $engagement) {
            if (isset($leaving[$engagement->getId()])) {
                $leftOut[] = ['engagement' => $engagement, 'rule' => $leaving[$engagement->getId()]];
            } else {
                $kept[] = $engagement;
            }
        }

        return SaleRuleVerdict::decided($kept, $leftOut);
    }

    /**
     * @param list<Engagement> $engagements
     * @return list<int> Each collaborator who holds one of them, once.
     */
    protected function candidatesOf(array $engagements): array
    {
        return array_values(array_unique(array_map(static fn(Engagement $engagement): int => $engagement->getCollaboratorId(), $engagements)));
    }

    protected function logUnchecked(Throwable $e, ?int $transactionId, int $opportunityId, int $programId): void
    {
        $this->logger->error('Siren could not check who placed this sale, so its rewards in this program are held for review.', [
            'exception' => $e,
            'transactionId' => $transactionId,
            'opportunityId' => $opportunityId,
            'programId' => $programId,
        ]);
    }

    /**
     * Runs the scoring of one program group on one sale, lead or event.
     *
     * While it runs, the group may ask {@see rankable()} which clicks can
     * rank its programs. That judges every program of the group at once,
     * reading the rules of all of them in one query and the buyer once for
     * every collaborator who clicked. Each program the group then scores is
     * judged by the verdict it was ranked by, so it reads nothing again.
     * Nothing is held once the work returns.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function whileScoringGroup(int $opportunityId, ?int $transactionId, string $conversionType, callable $work): mixed
    {
        $outer = $this->group;
        $this->group = new SaleRuleGroupScope($opportunityId, $transactionId, $conversionType !== self::SALE);

        try {
            return $work();
        } finally {
            $this->group = $outer;
        }
    }

    /**
     * The engagements a program group may rank its programs by: all of
     * them but the active ones their own program's rules leave out of this
     * sale. A click a program's rules leave out cannot earn there, so it
     * steers nothing. A click in a program whose rules keep it still ranks,
     * whatever another program's rules say. Spent and cancelled engagements
     * are no rule's business and stay as they are.
     *
     * When the buyer or the rules cannot be read, nobody is left out, as
     * the program keeps every engagement then and holds its rewards. Outside
     * {@see whileScoringGroup()} every engagement ranks.
     *
     * @param list<Engagement> $engagements Every engagement the group's programs hold on the opportunity, any status.
     * @return list<Engagement>
     */
    public function rankable(array $engagements): array
    {
        if ($this->group === null) {
            return $engagements;
        }

        $byProgram = [];

        foreach ($engagements as $engagement) {
            if ($engagement->getStatus() === 'active') {
                $byProgram[$engagement->getProgramId()][] = $engagement;
            }
        }

        $leftOut = [];

        foreach ($this->judgeGroup($byProgram) as $verdict) {
            foreach ($verdict->leftOut() as ['engagement' => $engagement]) {
                $leftOut[$engagement->getId()] = true;
            }
        }

        return array_values(array_filter($engagements, static fn(Engagement $engagement): bool => !isset($leftOut[$engagement->getId()])));
    }

    /**
     * Judges each program's active engagements on the group's sale, with
     * one read of the rules and one buyer, and holds each verdict for the
     * program's scoring. A failure is held too, and logged when the program
     * is scored, so a program the group never reaches logs nothing.
     *
     * @param array<int, list<Engagement>> $byProgram
     * @return array<int, SaleRuleVerdict>
     */
    protected function judgeGroup(array $byProgram): array
    {
        $scope = $this->group;

        if ($scope === null || $byProgram === []) {
            return [];
        }

        $verdicts = [];

        if ($this->exemption->isActive()) {
            foreach ($byProgram as $programId => $engagements) {
                $verdicts[$programId] = SaleRuleVerdict::keepAll($engagements);
            }

            $scope->verdicts = $verdicts + $scope->verdicts;

            return $verdicts;
        }

        try {
            $rulesOf = $this->settings->rulesOnEach(SaleRuleSettings::PROGRAM, array_keys($byProgram));
        } catch (Throwable $e) {
            foreach ($byProgram as $programId => $engagements) {
                $verdicts[$programId] = SaleRuleVerdict::unchecked($engagements);
                $scope->failures[$programId] = $e;
            }

            $scope->verdicts = $verdicts + $scope->verdicts;

            return $verdicts;
        }

        $buyer = $scope->buyer ??= $this->buyerOf(
            $scope->opportunityId,
            $scope->transactionId,
            $this->candidatesOf(array_merge(...array_values($byProgram)))
        );

        foreach ($byProgram as $programId => $engagements) {
            $rules = $this->rulesThatJudge($rulesOf[$programId] ?? [], $scope->everyConversion);

            if ($rules === []) {
                $verdicts[$programId] = SaleRuleVerdict::keepAll($engagements);

                if (!$scope->everyConversion) {
                    $scope->markOnly[$programId] = true;
                }

                continue;
            }

            try {
                $verdicts[$programId] = $this->sortOut($rules, $buyer, $engagements);
            } catch (Throwable $e) {
                $verdicts[$programId] = SaleRuleVerdict::unchecked($engagements);
                $scope->failures[$programId] = $e;
            }
        }

        $scope->verdicts = $verdicts + $scope->verdicts;

        return $verdicts;
    }

    /**
     * Leaves out of the sale each click a losing program's rules left out,
     * for each program the group never scored because another won first.
     * The click is cancelled and carries the rule's note, as it would have
     * had the program run, so the group's note never lists it as a near
     * miss: it could not have earned there. Call it before the group reads
     * its losers' active engagements. Outside a group it does nothing.
     *
     * @param array<int> $programIds The programs that lost in the group.
     */
    public function leaveOutOfLosers(array $programIds): void
    {
        $scope = $this->group;

        if ($scope === null) {
            return;
        }

        foreach ($programIds as $programId) {
            if (isset($scope->settled[$programId]) || !isset($scope->verdicts[$programId])) {
                continue;
            }

            $scope->settled[$programId] = true;
            $leftOut = $scope->verdicts[$programId]->leftOut();

            if ($leftOut !== []) {
                $this->leaveOut(SaleRuleVerdict::decided([], $leftOut), $scope->transactionId);
            }
        }
    }

    /**
     * The engagements a renewal's rules would leave out, among those of
     * renewal-only programs in one group, judged by the sale it renews.
     * The renewal picks one program of the group by the group's order
     * before its rules run, and a click a program's rules leave out cannot
     * earn there, so it must not decide which one renews.
     *
     * It reads the rules of every program in one query and the buyer once
     * for every collaborator, and marks nothing: the renewal's own check
     * does that when the chosen program is scored. When the rules or the
     * buyer cannot be read it leaves nobody out, and the renewal's check
     * then holds its rewards, as on any failed read.
     *
     * @param int $opportunityId The renewed sale's opportunity.
     * @param int|null $transactionId The renewed sale.
     * @param array<int, list<Engagement>> $byProgram Each program's sale-time engagements.
     * @return array<int, true> The ids of the engagements left out.
     */
    public function leftOutOfRenewalRanking(int $opportunityId, ?int $transactionId, array $byProgram): array
    {
        if ($byProgram === [] || $this->exemption->isActive()) {
            return [];
        }

        try {
            $rulesOf = $this->settings->rulesOnEach(SaleRuleSettings::PROGRAM, array_keys($byProgram));
            $buyer = new OwnPurchaseSaleBuyer($this->ownPurchases, $opportunityId, $transactionId, $this->candidatesOf(array_merge(...array_values($byProgram))));
            $leftOut = [];

            foreach ($byProgram as $programId => $engagements) {
                $rules = $rulesOf[$programId] ?? [];

                if ($rules === []) {
                    continue;
                }

                foreach ($this->sortOut($rules, $buyer, $engagements)->leftOut() as ['engagement' => $engagement]) {
                    $leftOut[$engagement->getId()] = true;
                }
            }

            return $leftOut;
        } catch (Throwable $e) {
            $this->logger->info('Siren could not check who placed a renewed sale, so every click ranks the renewal\'s program group.', [
                'exception' => $e,
                'transactionId' => $transactionId,
            ]);

            return [];
        }
    }

    /**
     * The verdict a program was ranked by, for the engagements its scoring
     * reads, when the group being scored judged them all. Null when the
     * program must be judged afresh: outside a group, on another sale, or
     * when it holds an engagement the group did not judge.
     *
     * @param list<Engagement> $engagements
     */
    protected function heldVerdict(int $programId, int $opportunityId, ?int $transactionId, array $engagements, bool $everyConversion): ?SaleRuleVerdict
    {
        $scope = $this->group;

        if ($scope === null || !$scope->isFor($opportunityId, $transactionId, $everyConversion) || !isset($scope->verdicts[$programId])) {
            return null;
        }

        $verdict = $scope->verdicts[$programId];
        $ids = array_map(static fn(Engagement $engagement): int => $engagement->getId(), $engagements);

        if (array_diff($ids, $verdict->engagementIds()) !== []) {
            return null;
        }

        $scope->settled[$programId] = true;

        if (isset($scope->failures[$programId])) {
            $this->logUnchecked($scope->failures[$programId], $transactionId, $opportunityId, $programId);
            unset($scope->failures[$programId]);
        }

        if (isset($scope->markOnly[$programId])) {
            unset($scope->markOnly[$programId]);
            $this->markOnly($opportunityId, $transactionId, $engagements, null, $scope->buyer);
        }

        return $verdict->only($ids);
    }

    /**
     * The engagements among these that a manager's credit by hand made, by
     * their trigger type. Read only when a rule leaves someone out, in one
     * query. A site whose engagements table has no trigger type column
     * cannot tell, and the rules judge every engagement as before.
     *
     * @param list<int> $engagementIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function manualAmong(array $engagementIds): array
    {
        if ($engagementIds === [] || $this->triggerTypes === null || !$this->triggerTypes->isPresent()) {
            return [];
        }

        return array_map(
            static fn(Engagement $engagement): int => $engagement->getId(),
            Rows::of($this->engagements->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $engagementIds],
                ['column' => 'triggerType', 'operator' => '=', 'value' => Manual::getId()],
            ]), Engagement::class)
        );
    }

    /**
     * The buyer of one sale, asked about every collaborator who may be
     * credited on it. It reads once, when a rule first asks, and holds the
     * answer for the work that made it.
     *
     * @param int $opportunityId The sale's opportunity, or a renewal's original one.
     * @param int|null $transactionId The sale, or a renewal's original sale.
     * @param list<int> $candidates
     * @param int|null $renewalId The renewal being judged, or null for a sale. A renewal also reads whether the renewed sale's customer could not be recorded.
     */
    public function buyerOf(int $opportunityId, ?int $transactionId, array $candidates, ?int $renewalId = null): SaleBuyer
    {
        return new OwnPurchaseSaleBuyer(
            $this->ownPurchases,
            $opportunityId,
            $transactionId,
            $candidates,
            $this->marks,
            $renewalId === null ? null : $this->unrecorded,
            $renewalId
        );
    }

    /**
     * Reads who bought a sale no rule judges, only to mark an own purchase,
     * so the portal can tell a points program's own purchase from a
     * referral. A sale nobody engaged never reaches here. A failed read
     * marks nothing and holds nothing, since no rule asked: it is logged as
     * information.
     *
     * @param list<Engagement> $engagements
     * @param SaleBuyer|null $groupBuyer The buyer a program group already holds for the sale, read at most once for all its programs.
     */
    protected function markOnly(int $opportunityId, ?int $transactionId, array $engagements, ?int $renewalId, ?SaleBuyer $groupBuyer = null): void
    {
        if ($this->marks === null || $transactionId === null) {
            return;
        }

        $buyer = $groupBuyer instanceof OwnPurchaseSaleBuyer
            ? $groupBuyer
            : new OwnPurchaseSaleBuyer($this->ownPurchases, $opportunityId, $transactionId, $this->candidatesOf($engagements), $this->marks, null, $renewalId);

        try {
            $buyer->read();
        } catch (Throwable $e) {
            $this->logger->info('Siren could not read who placed a sale, so it is not marked as anyone\'s own purchase.', [
                'exception' => $e,
                'transactionId' => $transactionId,
            ]);
        }
    }

    /**
     * Whether a distributor's rules leave the collaborator out of the sale.
     *
     * Nobody is left out of a manager's credit by hand. A distributor counts
     * nothing for someone a rule would leave out on a read that failed, so a
     * failure throws, and the caller skips the distributor.
     *
     * @throws DatastoreErrorException When the rules or the buyer cannot be read.
     */
    public function distributorLeavesOut(int $distributorId, SaleBuyer $buyer, int $collaboratorId): bool
    {
        if ($this->exemption->isActive()) {
            return false;
        }

        try {
            foreach ($this->settings->rulesOn(SaleRuleSettings::DISTRIBUTOR, $distributorId) as $rule) {
                if ($rule->leavesOut($buyer, $collaboratorId)) {
                    return true;
                }
            }
        } catch (DatastoreErrorException $e) {
            throw $e;
        } catch (Throwable $e) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a datastore failure for the log or a JSON error response; never echoed as HTML.
            throw new DatastoreErrorException(\esc_html('The sale rules of a distributor could not be read: ' . $e->getMessage()), 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        return false;
    }

    /**
     * Cancels each engagement a rule left out of a sale, so the resolver
     * chooses without it, and says why on the sale. Returns the verdict the
     * sale is scored by.
     *
     * When a cancel fails, the resolver could still pick the engagement that
     * was left out, so nobody can tell who the sale pays. The engagements
     * already cancelled are put back, nobody is left out, and the verdict
     * comes back unchecked, so the program's rewards are held for review as
     * on a failed read.
     *
     * A renewal writes nothing: its engagements belong to the original sale.
     */
    public function leaveOut(SaleRuleVerdict $verdict, ?int $transactionId): SaleRuleVerdict
    {
        $cancelled = [];

        foreach ($verdict->leftOut() as ['engagement' => $engagement]) {
            try {
                $this->engagements->update($engagement->getId(), ['status' => 'cancelled']);
                $cancelled[] = $engagement;
            } catch (DatastoreErrorException $e) {
                $this->logger->error('Siren could not leave a collaborator out of this sale, so its rewards in this program are held for review.', [
                    'exception' => $e,
                    'transactionId' => $transactionId,
                    'engagementId' => $engagement->getId(),
                ]);

                $this->putBack($cancelled);

                return SaleRuleVerdict::unchecked([...$verdict->kept(), ...array_map(static fn(array $left): Engagement => $left['engagement'], $verdict->leftOut())]);
            }
        }

        foreach ($verdict->leftOut() as ['engagement' => $engagement, 'rule' => $rule]) {
            if ($transactionId !== null) {
                $this->leftOutOfSales?->record($transactionId, $engagement->getId());
            }

            $this->events->broadcast(new EngagementLeftOutOfSale($engagement, $transactionId, $rule->getLabel()));
        }

        return $verdict;
    }

    /**
     * Says on a renewal why each engagement a rule left out earned nothing
     * on it. The engagements belong to the original sale, so nothing is
     * cancelled.
     */
    public function announceLeftOutOfRenewal(SaleRuleVerdict $verdict, int $renewalId): void
    {
        foreach ($verdict->leftOut() as ['engagement' => $engagement, 'rule' => $rule]) {
            $this->events->broadcast(new EngagementLeftOutOfSale($engagement, $renewalId, $rule->getLabel()));
        }
    }

    /**
     * Restores engagements cancelled before a later cancel failed. One that
     * cannot be restored is logged, and stays out of the resolver's choice.
     *
     * @param list<Engagement> $engagements
     */
    protected function putBack(array $engagements): void
    {
        foreach ($engagements as $engagement) {
            try {
                $this->engagements->update($engagement->getId(), ['status' => $engagement->getStatus()]);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Holds every reward the program is about to make on the sale when its
     * rules could not run, and says so once on the sale.
     *
     * @param Conversion[] $conversions The program's conversions on the sale.
     * @param int|null $transactionId The sale or renewal whose rewards are held.
     */
    public function holdIfUnchecked(SaleRuleVerdict $verdict, array $conversions, int $programId, ?int $transactionId): void
    {
        if (!$verdict->isUnchecked()) {
            return;
        }

        foreach ($conversions as $conversion) {
            $this->holds->request($conversion->getId(), ObligationHoldReasons::OwnPurchaseUnchecked);
        }

        $this->events->broadcast(new SaleRulesUnchecked(
            $programId,
            $transactionId,
            array_values(array_unique(array_map(static fn(Engagement $engagement): int => $engagement->getCollaboratorId(), $verdict->kept())))
        ));
    }
}
