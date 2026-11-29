<?php

namespace Siren\Fulfillments\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Enums\PayoutSkipReasons;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Fulfillments\Core\Models\PayoutActor;
use Siren\Fulfillments\Core\Services\PayoutSkipRecorder;
use Siren\Fulfillments\Core\Interfaces\FulfillmentGenerationService as FulfillmentGenerationServiceInterface;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Models\Obligation;

class FulfillmentGenerationService implements FulfillmentGenerationServiceInterface
{
    public function __construct(
        protected ObligationDatastore $obligations,
        protected FulfillmentDatastore $fulfillments,
        protected PayoutDatastore $payouts,
        protected EventStrategy $event,
        protected CollaboratorAvailabilityService $collaboratorAvailability,
        protected ?PayoutSkipRecorder $skips = null,
        protected ?\Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy $logger = null
    ) {
    }

    /** @var list<Obligation> What the last run left out. */
    protected array $leftOut = [];

    /**
     * @inheritDoc
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    /**
     * @inheritDoc
     */
    public function generate(?array $obligationIds = null, ?PayoutActor $actor = null): array
    {
        $this->leftOut = [];

        // `approved` is the one payable status: the obligation's conversion was
        // approved, or a merchant approved the obligation by hand.
        $args = [
            ['column' => 'status', 'operator' => '=', 'value' => ObligationStatuses::Approved],
        ];

        if (!empty($obligationIds)) {
            $args[] = ['column' => 'id', 'operator' => 'IN', 'value' => Arr::cast($obligationIds, 'integer')];
        }

        $obligations = $this->obligations->andWhere($args);

        // A test sale's reward shows what a sale would earn. It is never
        // paid, even when an admin approves it.
        $obligations = Arr::filter($obligations, fn(Obligation $obligation) => !$obligation->isFromTestSale());

        // An obligation already tied to a live payout must NOT get another
        // one: re-approving obligations after a failed disbursement
        // used to mint a duplicate payout per regenerate. Failed payouts are
        // retried in place (see AutofulfillmentService), so regeneration
        // only covers obligations with no surviving payout at all.
        $obligations = Arr::filter($obligations, function (Obligation $obligation) {
            if ((int) $obligation->getPayoutId() === 0) {
                return true;
            }

            try {
                $this->payouts->find($obligation->getPayoutId());

                return false;
            } catch (\Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException) {
                return true; // Dangling reference — the payout is gone.
            }
        });

        // A collaborator who may not be paid now is left out: one in the
        // trash, one that no longer exists, one on their way in who isn't
        // active yet, and one turned away before they were ever active,
        // whose rewards the queue cancels. Their approved obligations stay
        // approved, so restoring or activating the collaborator puts them
        // straight back into the next generation. An obligation whose collaborator no longer exists
        // has nobody to pay at all and is left alone too.
        $notPaid = $this->collaboratorAvailability->notPaidNow(
            array_map(fn(Obligation $obligation) => $obligation->getCollaboratorId(), $obligations)
        );
        $left = Arr::filter(
            $obligations,
            fn(Obligation $obligation) => isset($notPaid[$obligation->getCollaboratorId()])
        );
        $obligations = Arr::filter(
            $obligations,
            fn(Obligation $obligation) => !isset($notPaid[$obligation->getCollaboratorId()])
        );
        $this->leftOut = array_values($left);
        $this->noteLeftOut($left, $notPaid, $actor);

        if (empty($obligations)) {
            return [];
        }

        $fulfillments = [];
        $obligationGroups = Arr::group($obligations, 'awardType');

        foreach ($obligationGroups as $obligationGroup) {
            /** @var Fulfillment $fulfillment */
            $fulfillment = $this->fulfillments->create([]);
            $fulfillments[] = $fulfillment;
            $this->event->broadcast(new FulfillmentCreated($fulfillment, $actor));

            /** @var Obligation[][] $obligationsGroupedByCollaborator */
            $obligationsGroupedByCollaborator = Arr::group($obligationGroup, 'collaboratorId');

            foreach ($obligationsGroupedByCollaborator as $obligationsGroupedByCollaboratorItem) {
                /** @var Payout $payout */
                $payout = $this->payouts->create([
                    'fulfillmentId' => $fulfillment->getId(),
                    'collaboratorId' => $obligationsGroupedByCollaboratorItem[0]->getCollaboratorId(),
                    'currency' => $obligationsGroupedByCollaboratorItem[0]->getAwardType(),
                    'status' => 'unpaid',
                    'value' => array_sum(Arr::pluck($obligationsGroupedByCollaboratorItem, 'value')),
                ]);
                $this->event->broadcast(new PayoutCreated($payout, $actor));

                foreach ($obligationsGroupedByCollaboratorItem as $obligation) {
                    $this->obligations->update($obligation->getId(), [
                        'payoutId' => $payout->getId(),
                        'status' => 'complete',
                    ]);
                    $this->event->broadcast(new ObligationCompleted($obligation, $payout->getId()));
                }
            }
        }

        return $fulfillments;
    }

    /**
     * Says in the collaborators' activity that their approved rewards were
     * left out. Each reward is noted once ({@see PayoutSkipRecorder}), and a
     * failure here never changes which payouts are generated.
     *
     * @param Obligation[] $left
     * @param array<int, string> $notPaid Why each collaborator may not be paid now.
     */
    protected function noteLeftOut(array $left, array $notPaid, ?PayoutActor $actor): void
    {
        if ($this->skips === null || $left === []) {
            return;
        }

        foreach (Arr::group($left, 'collaboratorId') as $obligations) {
            try {
                $obligations = array_values($obligations);
                $collaboratorId = $obligations[0]->getCollaboratorId();

                // Each reward of a person turned away before they were ever
                // active gets its own note when it is cancelled.
                if (($notPaid[$collaboratorId] ?? null) === CollaboratorAvailabilityService::NOT_PAID_TURNED_AWAY) {
                    continue;
                }

                $reason = ($notPaid[$collaboratorId] ?? null) === CollaboratorAvailabilityService::NOT_PAID_NOT_YET_ACTIVE
                    ? PayoutSkipReasons::CollaboratorNotYetActive
                    : PayoutSkipReasons::CollaboratorGone;
                $this->skips->skipGeneration($collaboratorId, $obligations, $actor, $reason);
            } catch (\Throwable $e) {
                // The rewards stay approved. Only the note is lost.
                $this->logger?->error('Approved rewards were left out of payouts, and recording why failed: ' . $e->getMessage(), ['exception' => $e]);
            }
        }
    }
}
