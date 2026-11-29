<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Conversions\Core\Interfaces\ManualAttribution;
use Siren\Conversions\Core\Services\OwnPurchaseExemption;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Programs\Core\Services\ProgramsFromConversionTypeService;
use Siren\Transactions\Core\Models\Transaction;

class ManualAttributionService implements ManualAttribution
{
    private const COMPLETE = 'complete';

    public function __construct(
        protected EventStrategy $event,
        protected OpportunityCreateOrUpdateService  $opportunityCreateOrUpdateService,
        protected TransactionConversionAutoApprover $autoApprover,
        protected ProgramsFromConversionTypeService $programs,
        protected ?OwnPurchaseExemption $exemption = null
    )
    {

    }

    /**
     * Attributes a transaction to a collaborator by creating an opportunity and triggering manual attribution and conversion initialization events.
     *
     * Any transaction can be credited this way, including a sale that was
     * recorded with no opportunity. When the sale names a customer, the new
     * opportunity is linked to them as the request is handled, so the
     * customer's later sales find it. When no program takes the conversion
     * type, nothing could be awarded, so no opportunity is opened.
     *
     * @param Transaction $transaction The transaction to attribute to the collaborator.
     * @param Collaborator $collaborator The collaborator receiving credit for the transaction.
     * @param string $type The conversion type identifier for this attribution.
     * @param int|null $actorId The member who asked for it, or null when no person did.
     * @return void
     * @see ManualAttributionRequested
     * @see ConversionInitialized
     * @see TransactionConversionAutoApprover
     */
    public function attributeTransaction(Transaction $transaction, Collaborator $collaborator, string $type, ?int $actorId = null): void
    {
        if (!$this->aProgramTakes($type)) {
            return;
        }

        $opportunity = $this->opportunityCreateOrUpdateService->createOrUpdateOpportunity();

        $this->event->broadcast(new ManualAttributionRequested(
            $collaborator,
            $transaction,
            $opportunity,
            $actorId,
        ));

        // Triggers the conversion/obligation creation process. A manager
        // who credits a sale by hand has chosen who earns it, the buyer
        // included, so no sale rule judges it.
        $initialize = fn() => $this->event->broadcast(new ConversionInitialized(
            $opportunity->getId(),
            $transaction,
            $type
        ));

        if ($this->exemption === null) {
            $initialize();
        } else {
            $this->exemption->run($initialize);
        }

        // The transaction completed before this conversion existed, so the
        // TransactionCompleted event that drives auto-approval has already
        // come and gone. Apply the program's autoApprove setting now.
        // Completion is not broadcast again, because the transaction did not
        // complete a second time and its webhook must fire once.
        if ($transaction->getStatus() === self::COMPLETE) {
            $this->autoApprover->approveFor($transaction);
        }
    }

    /**
     * Whether a program takes the conversion type. A failed read is
     * treated as yes, and the conversion step decides as it always has.
     */
    protected function aProgramTakes(string $type): bool
    {
        try {
            return $this->programs->getProgramsForConversionType($type) !== [];
        } catch (DatastoreErrorException $e) {
            return true;
        }
    }
}
