<?php

namespace Siren\Conversions\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

class RegisterCoreConversionResolvers implements CanHandle
{
    protected ObligationDatastore $obligationDatastore;

    /**
     * @param TransactionDatastore|null $transactions Reads whether a conversion's sale was a test. The container always supplies it.
     */
    public function __construct(ObligationDatastore $obligationDatastore, protected ?TransactionDatastore $transactions = null)
    {
        $this->obligationDatastore = $obligationDatastore;
    }

    /**
     * Registers core conversion field resolvers for basic conversion data.
     *
     * @param ConversionResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        // Cache obligations to avoid multiple queries for the same obligation
        $obligationCache = [];

        $getObligation = function (?int $obligationId) use (&$obligationCache): ?Obligation {
            if ($obligationId === null) {
                return null;
            }
            if (!isset($obligationCache[$obligationId])) {
                try {
                    $obligationCache[$obligationId] = $this->obligationDatastore->find($obligationId);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $obligationCache[$obligationId] = null;
                }
            }
            return $obligationCache[$obligationId];
        };

        $event->addResolver('id', fn(Conversion $conversion) => $conversion->getId());
        $event->addResolver('engagementId', fn(Conversion $conversion) => $conversion->getEngagementId());
        $event->addResolver('transactionId', fn(Conversion $conversion) => $conversion->getTransactionId());

        // Only return obligation ID if the obligation exists and is not in draft status
        $event->addResolver('obligationId', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            if ($obligation === null || $obligation->getStatus() === 'draft') {
                return null;
            }
            return $obligation->getId();
        });

        // The id of the obligation while it is still a draft, which is the
        // case until the conversion is approved. `obligationId` stays null for
        // a draft, as it always has, so nothing reads the reward as issued.
        // This field lets the conversion page show the reward that approval
        // will produce.
        $event->addResolver('draftObligationId', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            if ($obligation === null || $obligation->getStatus() !== ObligationStatuses::Draft) {
                return null;
            }
            return $obligation->getId();
        });

        // The reward amount for the conversion is the value of its obligation
        // (cents-as-int). The shared conversion tables (transaction / program /
        // collaborator detail) render `amount`; without a resolver it was always
        // absent and the column showed "—". Resolved regardless of obligation
        // status so a still-pending reward is visible. Null when unbound.
        $event->addResolver('amount', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            return $obligation === null ? null : $obligation->getValue();
        });

        // Same underlying value under the field name the conversion schema uses
        // for the obligation reward, kept in sync with `amount`.
        $event->addResolver('obligationValue', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            return $obligation === null ? null : $obligation->getValue();
        });

        // The currency of the reward. Resolved whenever `amount` is, so a
        // screen never has to guess which currency the number is in.
        $event->addResolver('obligationAwardType', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            return $obligation === null ? null : $obligation->getAwardType();
        });

        // Follows `obligationId`: a draft obligation is not shown as issued yet.
        $event->addResolver('obligationStatus', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            if ($obligation === null || $obligation->getStatus() === 'draft') {
                return null;
            }
            return $obligation->getStatus();
        });

        // Why the reward waits for an admin's review, while it does. The
        // conversion page shows it beside the approve and reject actions,
        // which settle it. Null for a reward that is not held.
        $event->addResolver('obligationHoldReason', function (Conversion $conversion) use ($getObligation) {
            $obligation = $getObligation($conversion->getObligationId());
            return $obligation !== null && $obligation->isHeldForReview() ? $obligation->getHoldReason() : null;
        });

        // Whether the conversion came from a test sale an admin sent. Lists
        // mark it, so nobody mistakes it for a real referral.
        $testSales = [];
        $event->addResolver('isTest', function (Conversion $conversion) use (&$testSales): bool {
            $transactionId = $conversion->getTransactionId();

            if ($transactionId === null || $this->transactions === null) {
                return false;
            }

            if (!array_key_exists($transactionId, $testSales)) {
                try {
                    /** @var Transaction $transaction */
                    $transaction = $this->transactions->find($transactionId);
                    $testSales[$transactionId] = $transaction->isTest();
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $testSales[$transactionId] = false;
                }
            }

            return $testSales[$transactionId];
        });

        $event->addResolver('status', fn(Conversion $conversion) => $conversion->getStatus());
        $event->addResolver('type', fn(Conversion $conversion) => $conversion->getType());
        $event->addResolver('dateCreated', fn(Conversion $conversion) => $conversion->getCreatedDate());
        $event->addResolver('dateModified', fn(Conversion $conversion) => $conversion->getModifiedDate());
    }
}
