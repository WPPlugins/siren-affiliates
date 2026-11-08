<?php

namespace Siren\Notes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Notes\Core\Events\NoteRecordLookupRegistryInitiated;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;

/**
 * Says which datastore checks that a record of each type every build ships
 * exists, for the records a handwritten note can name. The datastores are
 * tenant scoped, so a record of another organization reads as missing.
 *
 * @implements CanHandle<NoteRecordLookupRegistryInitiated>
 */
class RegisterDefaultNoteRecordLookups implements CanHandle
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected ObligationDatastore $obligations,
        protected ConversionDatastore $conversions,
        protected PayoutDatastore $payouts,
        protected FulfillmentDatastore $fulfillments,
        protected EngagementDatastore $engagements,
        protected ProgramDatastore $programs,
        protected TransactionDatastore $transactions,
        protected OpportunityDatastore $opportunities
    ) {
    }

    /**
     * @param NoteRecordLookupRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addLookup('collaborator', $this->collaborators);
        $event->addLookup('obligation', $this->obligations);
        $event->addLookup('conversion', $this->conversions);
        $event->addLookup('payout', $this->payouts);
        $event->addLookup('fulfillment', $this->fulfillments);
        $event->addLookup('engagement', $this->engagements);
        $event->addLookup('program', $this->programs);
        $event->addLookup('transaction', $this->transactions);
        $event->addLookup('opportunity', $this->opportunities);
    }
}
