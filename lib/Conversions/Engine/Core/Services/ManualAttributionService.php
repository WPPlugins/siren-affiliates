<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Conversions\Core\Interfaces\ManualAttribution;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Transactions\Core\Models\Transaction;

class ManualAttributionService implements ManualAttribution
{
    private const COMPLETE = 'complete';

    public function __construct(
        protected EventStrategy $event,
        protected OpportunityCreateOrUpdateService  $opportunityCreateOrUpdateService,
        protected TransactionConversionAutoApprover $autoApprover
    )
    {

    }

    /**
     * Attributes a transaction to a collaborator by creating an opportunity and triggering manual attribution and conversion initialization events.
     *
     * @param Transaction $transaction The transaction to attribute to the collaborator.
     * @param Collaborator $collaborator The collaborator receiving credit for the transaction.
     * @param string $type The conversion type identifier for this attribution.
     * @return void
     * @see ManualAttributionRequested
     * @see ConversionInitialized
     * @see TransactionConversionAutoApprover
     */
    public function attributeTransaction(Transaction $transaction, Collaborator $collaborator, string $type): void
    {
        $opportunity = $this->opportunityCreateOrUpdateService->createOrUpdateOpportunity();

        $this->event->broadcast(new ManualAttributionRequested(
            $collaborator,
            $transaction,
            $opportunity,
        ));

        // Triggers the conversion/obligation creation process.
        $this->event->broadcast(new ConversionInitialized(
            $opportunity->getId(),
            $transaction,
            $type
        ));

        // The transaction completed before this conversion existed, so the
        // TransactionCompleted event that drives auto-approval has already
        // come and gone. Apply the program's autoApprove setting now.
        // Completion is not broadcast again, because the transaction did not
        // complete a second time and its webhook must fire once.
        if ($transaction->getStatus() === self::COMPLETE) {
            $this->autoApprover->approveFor($transaction);
        }
    }
}