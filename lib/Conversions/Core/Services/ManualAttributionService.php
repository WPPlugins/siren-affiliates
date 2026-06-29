<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Transactions\Core\Models\Transaction;

class ManualAttributionService
{
    public function __construct(
        protected EventStrategy $event,
        protected OpportunityCreateOrUpdateService  $opportunityCreateOrUpdateService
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
    }
}