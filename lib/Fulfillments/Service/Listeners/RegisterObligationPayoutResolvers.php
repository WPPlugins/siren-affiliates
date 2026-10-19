<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Lets an obligation describe the payout it was put in.
 *
 * An obligation stores a payout id. The screen that shows the obligation
 * links to the fulfillment that holds that payout, which is a different id,
 * and says whether and when the payout was paid. Every field is null when the
 * obligation is in no payout or the payout is gone.
 *
 * @implements CanHandle<ObligationResolverRegistryInitiated>
 */
class RegisterObligationPayoutResolvers implements CanHandle
{
    public function __construct(protected PayoutDatastore $payouts)
    {
    }

    /**
     * @param ObligationResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $cache = [];

        $getPayout = function (Obligation $obligation) use (&$cache): ?Payout {
            $payoutId = $obligation->getPayoutId();

            if (!$payoutId) {
                return null;
            }

            if (!array_key_exists($payoutId, $cache)) {
                try {
                    $payout = $this->payouts->find($payoutId);
                    $cache[$payoutId] = $payout instanceof Payout ? $payout : null;
                } catch (RecordNotFoundException | DatastoreErrorException $e) {
                    $cache[$payoutId] = null;
                }
            }

            return $cache[$payoutId];
        };

        $event->addResolver('fulfillmentId', fn(Obligation $o) => $getPayout($o)?->getFulfillmentId());
        $event->addResolver('payoutStatus', fn(Obligation $o) => $getPayout($o)?->getStatus());
        $event->addResolver('payoutDate', fn(Obligation $o) => $getPayout($o)?->getPaidDate());
    }
}
