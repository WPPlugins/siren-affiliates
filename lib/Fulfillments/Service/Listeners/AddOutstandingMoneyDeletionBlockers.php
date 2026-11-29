<?php

namespace Siren\Fulfillments\Service\Listeners;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Configs\Core\Models\CustomCurrency;
use Siren\Core\Core\Events\DeletionBlockersRequested;
use Siren\Fulfillments\Service\Services\OutstandingMoneyService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\RewardsEarnedBeforeActive;
use Siren\Programs\Core\Models\Program;

/**
 * Refuses a permanent delete while money is still owed through the record.
 *
 * A collaborator with unpaid payouts could be deleted for good, and the
 * payouts stayed behind with nobody to pay. The same held for a program with
 * open rewards and a currency that payouts were written in. This listener
 * answers {@see DeletionBlockersRequested} for those records with what is
 * still owed.
 *
 * An obligation that already sits inside a payout is blocked too. Removing it
 * would leave the payout's total describing rewards that no longer exist. And
 * a conversion is blocked while the obligation issued for it exists, because
 * the conversion is the obligation's only link to its program and its sale.
 *
 * A collaborator who has never been active is not held to the rewards they
 * earned on their way in. Those wait for an account that never comes, so the
 * delete cancels them first ({@see RewardsEarnedBeforeActive::cancelOnDeletion()})
 * and they are not counted here.
 *
 * If the count itself fails, the delete is refused. A guard that cannot check
 * must not wave the delete through.
 *
 * @implements CanHandle<DeletionBlockersRequested>
 */
class AddOutstandingMoneyDeletionBlockers implements CanHandle
{
    protected OutstandingMoneyService $money;
    protected ObligationDatastore $obligations;
    protected ConversionDatastore $conversions;
    protected LoggerStrategy $logger;

    public function __construct(
        OutstandingMoneyService $money,
        ObligationDatastore $obligations,
        ConversionDatastore $conversions,
        LoggerStrategy $logger,
        protected ?RewardsEarnedBeforeActive $earnedBeforeActive = null
    ) {
        $this->conversions = $conversions;
        $this->money = $money;
        $this->obligations = $obligations;
        $this->logger = $logger;
    }

    /**
     * @param DeletionBlockersRequested $event
     */
    public function handle(Event $event): void
    {
        try {
            switch ($event->getRecordType()) {
                case Collaborator::class:
                    $this->addOpenObligations($event, max(0,
                        $this->money->countOpenObligationsForCollaborator((int) $event->getRecordId())
                        - ($this->earnedBeforeActive?->countCancelledOnDeletion((int) $event->getRecordId()) ?? 0)
                    ));
                    $this->addUnpaidPayouts($event, $this->money->countUnpaidPayoutsForCollaborator((int) $event->getRecordId()));
                    break;

                case Program::class:
                    $counts = $this->money->countForProgram((int) $event->getRecordId());
                    $this->addOpenObligations($event, $counts['openObligations']);
                    $this->addUnpaidPayouts($event, $counts['unpaidPayouts']);
                    break;

                case CustomCurrency::class:
                    $this->addOpenObligations($event, $this->money->countOpenObligationsForCurrency((string) $event->getRecordId()));
                    $this->addUnpaidPayouts($event, $this->money->countUnpaidPayoutsForCurrency((string) $event->getRecordId()));
                    break;

                case Obligation::class:
                    $this->addPayoutMembership($event);
                    break;

                case Conversion::class:
                    $this->addIssuedObligation($event);
                    break;
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $event->addBlocker(
                'uncheckedMoney',
                1,
                'money record that could not be checked',
                'money records that could not be checked'
            );
        }
    }

    protected function addOpenObligations(DeletionBlockersRequested $event, int $count): void
    {
        $event->addBlocker(
            'openObligations',
            $count,
            'obligation that has not been paid out',
            'obligations that have not been paid out'
        );
    }

    protected function addUnpaidPayouts(DeletionBlockersRequested $event, int $count): void
    {
        $event->addBlocker('unpaidPayouts', $count, 'unpaid payout', 'unpaid payouts');
    }

    /**
     * A conversion is how an obligation knows its program and its sale. While
     * the obligation exists, the conversion has to stay, or the reward loses
     * both and the program's own delete guard can no longer see it.
     *
     * @throws DatastoreErrorException
     */
    protected function addIssuedObligation(DeletionBlockersRequested $event): void
    {
        try {
            /** @var Conversion $conversion */
            $conversion = $this->conversions->find((int) $event->getRecordId());
            $obligationId = (int) $conversion->getObligationId();

            if ($obligationId <= 0) {
                return;
            }

            $this->obligations->find($obligationId);
        } catch (RecordNotFoundException $e) {
            return;
        }

        $event->addBlocker('obligation', 1, 'obligation that was issued for it', 'obligations that were issued for it');
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function addPayoutMembership(DeletionBlockersRequested $event): void
    {
        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligations->find((int) $event->getRecordId());
        } catch (RecordNotFoundException $e) {
            return;
        }

        if ($this->money->payoutExists((int) $obligation->getPayoutId())) {
            $event->addBlocker('payout', 1, 'payout that includes it', 'payouts that include it');
        }
    }
}
