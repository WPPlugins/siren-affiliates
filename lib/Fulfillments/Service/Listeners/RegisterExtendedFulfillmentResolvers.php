<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Collaborators\Core\Services\CollaboratorLabelService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Adapters\PayoutAdapter;
use Siren\Fulfillments\Core\Models\Fulfillment;

class RegisterExtendedFulfillmentResolvers implements CanHandle
{
    protected PayoutDatastore $payoutDatastore;
    protected PayoutAdapter $payoutAdapter;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorLabelService $collaboratorLabels;

    public function __construct(
        PayoutDatastore $payoutDatastore,
        PayoutAdapter $payoutAdapter,
        CollaboratorDatastore $collaboratorDatastore,
        CollaboratorLabelService $collaboratorLabels
    ) {
        $this->collaboratorLabels = $collaboratorLabels;
        $this->payoutDatastore = $payoutDatastore;
        $this->payoutAdapter = $payoutAdapter;
        $this->collaboratorDatastore = $collaboratorDatastore;
    }

    public function handle(Event $event): void
    {
        $payoutCache = [];
        $collaboratorCache = [];

        $getPayouts = function (Fulfillment $f) use (&$payoutCache) {
            $id = $f->getId();
            if (!isset($payoutCache[$id])) {
                try {
                    $payoutCache[$id] = $this->payoutDatastore->andWhere([
                        ['column' => 'fulfillmentId', 'operator' => '=', 'value' => $id]
                    ]);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $payoutCache[$id] = [];
                }
            }
            return $payoutCache[$id];
        };

        $getCollaborator = function (int $collaboratorId) use (&$collaboratorCache) {
            if (!isset($collaboratorCache[$collaboratorId])) {
                try {
                    $collaboratorCache[$collaboratorId] = $this->collaboratorDatastore->find($collaboratorId);
                } catch (RecordNotFoundException $e) {
                    $collaboratorCache[$collaboratorId] = null;
                }
            }
            return $collaboratorCache[$collaboratorId];
        };

        $event->addResolver('payoutCount', function (Fulfillment $f) use ($getPayouts) {
            return count($getPayouts($f));
        });

        $event->addResolver('paidCount', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return count(array_filter($payouts, fn($p) => $p->getStatus() === 'paid'));
        });

        $event->addResolver('unpaidCount', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return count(array_filter($payouts, fn($p) => $p->getStatus() !== 'paid'));
        });

        $event->addResolver('totalValue', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return array_reduce($payouts, fn($sum, $p) => $sum + $p->getValue(), 0);
        });

        $event->addResolver('currency', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return !empty($payouts) ? $payouts[0]->getCurrency() : null;
        });

        $event->addResolver('payouts', function (Fulfillment $f) use ($getPayouts, $getCollaborator) {
            $payouts = $getPayouts($f);
            return array_map(function ($payout) use ($getCollaborator) {
                $payoutArray = $this->payoutAdapter->toArray($payout);
                $collaborator = $getCollaborator($payout->getCollaboratorId());
                $payoutArray['collaboratorName'] = $this->collaboratorLabels->label($collaborator, $payout->getCollaboratorId());
                return $payoutArray;
            }, $payouts);
        });

        // Payouts the provider refused. They are also inside unpaidCount,
        // which counts every payout that is not paid.
        /** @var FulfillmentResolverRegistryInitiated $event */
        $event->addResolver('failedCount', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return count(array_filter($payouts, fn($p) => $p->getStatus() === 'failed'));
        });

        // Payouts waiting on their collaborator's payout setup. They are
        // unpaid, so they are inside unpaidCount too, and never inside
        // failedCount.
        $event->addResolver('waitingCount', function (Fulfillment $f) use ($getPayouts) {
            $payouts = $getPayouts($f);
            return count(array_filter($payouts, fn($p) => $p->isWaitingOnCollaborator()));
        });
    }
}
