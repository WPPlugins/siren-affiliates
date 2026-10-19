<?php

namespace Siren\Fulfillments\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Fulfillments\Core\Interfaces\FulfillmentGenerationService as FulfillmentGenerationServiceInterface;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Models\Obligation;

class FulfillmentGenerationService implements FulfillmentGenerationServiceInterface
{
    public function __construct(
        protected ObligationDatastore $obligations,
        protected FulfillmentDatastore $fulfillments,
        protected PayoutDatastore $payouts,
        protected EventStrategy $event
    ) {
    }

    /**
     * @inheritDoc
     */
    public function generate(?array $obligationIds = null): array
    {
        $args = [
            ['column' => 'status', 'operator' => '=', 'value' => 'pending'],
            // A store credit reward a store's migration brought waits for an
            // org admin to approve the store's imported store credit, so no
            // payout pays it before. A migrated reward in a built-in currency is
            // never held, and is paid here as it would be on WordPress.
            ['column' => 'heldForProperty', 'operator' => 'IS NULL', 'value' => []],
        ];

        if (!empty($obligationIds)) {
            $args[] = ['column' => 'id', 'operator' => 'IN', 'value' => Arr::cast($obligationIds, 'integer')];
        }

        $obligations = $this->obligations->andWhere($args);

        // An obligation already tied to a live payout must NOT get another
        // one: re-marking obligations pending after a failed disbursement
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

        if (empty($obligations)) {
            return [];
        }

        $fulfillments = [];
        $obligationGroups = Arr::group($obligations, 'awardType');

        foreach ($obligationGroups as $obligationGroup) {
            /** @var Fulfillment $fulfillment */
            $fulfillment = $this->fulfillments->create([]);
            $fulfillments[] = $fulfillment;
            $this->event->broadcast(new FulfillmentCreated($fulfillment));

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
                $this->event->broadcast(new PayoutCreated($payout));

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
}
