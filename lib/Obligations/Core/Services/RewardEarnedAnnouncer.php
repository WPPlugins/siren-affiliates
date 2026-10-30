<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\RewardEarned;
use Siren\Obligations\Core\Events\RewardHeldForReview;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Utilities\Core\Interfaces\MomentLedger;

/**
 * Announces the rewards one sale or one distribution gave, as one
 * {@see RewardEarned} per collaborator.
 *
 * A sale's rewards are issued program by program, each as its own
 * {@see ObligationIssued}. The code that awards a whole sale runs that work
 * through {@see forSale()}. Every obligation issued while it runs is
 * gathered, and when it finishes the rewards are announced, grouped by
 * collaborator. Work that fails announces nothing. A distribution names its
 * shares once it has given them all, through {@see forDistribution()}.
 *
 * The moment, `reward-earned:{sale or distribution}:{collaborator}`, is
 * recorded the first time, so the same sale or distribution is not
 * announced twice to one collaborator.
 *
 * Each announcement names the property the rewards belong to, when the
 * platform's rewards carry one ({@see ObligationProperties}).
 *
 * A reward the engine held for an admin's review is not announced as earned,
 * since it may never be owed. A sale's held rewards are announced instead as
 * one {@see RewardHeldForReview} per collaborator, recorded under its own
 * moment, `reward-held:{sale}:{collaborator}`, so the admins hear once.
 */
class RewardEarnedAnnouncer
{
    /**
     * The work running now, innermost last, each with the rewards issued
     * while it runs, keyed by obligation id.
     *
     * @var list<array{moment: string, transactionId: ?int, opportunityId: ?int, distributionId: ?int, issued: array<int, ?int>}>
     */
    private array $running = [];

    public function __construct(
        protected ObligationDatastore $obligations,
        protected MomentLedger $moments,
        protected EventStrategy $events,
        protected LoggerStrategy $logger,
        protected ObligationProperties $properties
    ) {
    }

    /**
     * Runs the work that awards one sale, and announces what it earned.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function forSale(?int $transactionId, ?int $opportunityId, callable $work): mixed
    {
        $moment = $transactionId !== null && $transactionId > 0
            ? 'transaction:' . $transactionId
            : 'opportunity:' . (int) $opportunityId;

        return $this->during($moment, $work, $transactionId, $opportunityId, null);
    }

    /**
     * Announces the shares a completed distribution gave, once per
     * collaborator. Pass every share it gave, including any an earlier run
     * that stopped partway wrote, so a collaborator whose share came from
     * that run still hears. A collaborator announced before is not again.
     *
     * @param int[] $obligationIds The obligation behind each share.
     */
    public function forDistribution(int $distributionId, array $obligationIds): void
    {
        $this->announce([
            'moment' => 'distribution:' . $distributionId,
            'transactionId' => null,
            'opportunityId' => null,
            'distributionId' => $distributionId,
            'issued' => array_fill_keys(array_map('intval', $obligationIds), null),
        ]);
    }

    /**
     * Gathers a reward issued while a sale is awarded. A reward issued
     * outside that work, such as a distribution's share or one a connected
     * site hears from Siren Cloud, is not gathered.
     */
    public function gather(ObligationIssued $event): void
    {
        $last = count($this->running) - 1;

        if ($last < 0) {
            return;
        }

        $this->running[$last]['issued'][$event->getObligation()->getId()] = $event->getConversionId();
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    protected function during(string $moment, callable $work, ?int $transactionId, ?int $opportunityId, ?int $distributionId): mixed
    {
        $this->running[] = [
            'moment' => $moment,
            'transactionId' => $transactionId,
            'opportunityId' => $opportunityId,
            'distributionId' => $distributionId,
            'issued' => [],
        ];

        try {
            $result = $work();
        } finally {
            $finished = array_pop($this->running);
        }

        $this->announce($finished);

        return $result;
    }

    /**
     * @param array{moment: string, transactionId: ?int, opportunityId: ?int, distributionId: ?int, issued: array<int, ?int>} $finished
     */
    protected function announce(array $finished): void
    {
        if ($finished['issued'] === []) {
            return;
        }

        try {
            /** @var Obligation[] $obligations */
            $obligations = $this->obligations->findMultiple(array_keys($finished['issued']));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The rewards earned could not be announced.');

            return;
        }

        /** @var array<int, list<Obligation>> $byCollaborator */
        $byCollaborator = [];

        /** @var array<int, list<Obligation>> $heldByCollaborator */
        $heldByCollaborator = [];

        foreach ($obligations as $obligation) {
            // A reward of nothing, such as one a merchant entered by hand, has
            // nothing to tell the collaborator about, or for an admin to review.
            if ($obligation->getValue() <= 0) {
                continue;
            }

            // A held reward waits for an admin, who hears about it, and is
            // never announced as earned.
            if ($obligation->isHeldForReview()) {
                $heldByCollaborator[$obligation->getCollaboratorId()][] = $obligation;

                continue;
            }

            $byCollaborator[$obligation->getCollaboratorId()][] = $obligation;
        }

        $this->announceHeld($finished, $heldByCollaborator);

        foreach ($byCollaborator as $collaboratorId => $earned) {
            if (!$this->moments->first('reward-earned:' . $finished['moment'] . ':' . $collaboratorId)) {
                continue;
            }

            $conversionIds = $this->conversionIdsOf($finished, $earned);

            $this->events->broadcast(new RewardEarned(
                $collaboratorId,
                $earned,
                $conversionIds,
                $finished['transactionId'],
                $finished['opportunityId'],
                $finished['distributionId'],
                $this->propertyOf(array_map(static fn(Obligation $obligation): int => $obligation->getId(), $earned))
            ));
        }
    }

    /**
     * Announces a sale's held rewards, once per collaborator.
     *
     * @param array{moment: string, transactionId: ?int, opportunityId: ?int, distributionId: ?int, issued: array<int, ?int>} $finished
     * @param array<int, list<Obligation>> $heldByCollaborator
     */
    protected function announceHeld(array $finished, array $heldByCollaborator): void
    {
        foreach ($heldByCollaborator as $collaboratorId => $held) {
            if (!$this->moments->first('reward-held:' . $finished['moment'] . ':' . $collaboratorId)) {
                continue;
            }

            $this->events->broadcast(new RewardHeldForReview(
                $collaboratorId,
                $held,
                $this->conversionIdsOf($finished, $held),
                $finished['transactionId'],
                $finished['opportunityId'],
                $this->propertyOf(array_map(static fn(Obligation $obligation): int => $obligation->getId(), $held))
            ));
        }
    }

    /**
     * The conversion behind each reward, keyed by obligation id.
     *
     * @param array{moment: string, transactionId: ?int, opportunityId: ?int, distributionId: ?int, issued: array<int, ?int>} $finished
     * @param list<Obligation> $obligations
     * @return array<int, int>
     */
    protected function conversionIdsOf(array $finished, array $obligations): array
    {
        $conversionIds = [];

        foreach ($obligations as $obligation) {
            $conversionId = $finished['issued'][$obligation->getId()] ?? null;

            if ($conversionId !== null) {
                $conversionIds[$obligation->getId()] = $conversionId;
            }
        }

        return $conversionIds;
    }

    /**
     * The property the rewards belong to. A property that cannot be read
     * leaves the rewards with none, and never stops the announcement.
     *
     * @param int[] $obligationIds
     */
    protected function propertyOf(array $obligationIds): ?int
    {
        try {
            return $this->properties->sharedBy($obligationIds);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'The property of the rewards earned could not be read.');

            return null;
        }
    }
}
