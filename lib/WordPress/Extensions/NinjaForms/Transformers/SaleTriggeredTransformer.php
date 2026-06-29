<?php

namespace Siren\WordPress\Extensions\NinjaForms\Transformers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Extensions\NinjaForms\Adapters\NinjaFormsFieldIdAdapter;
use Siren\WordPress\Extensions\NinjaForms\Factories\SubToTransactionDetailsFactory;
use Siren\WordPress\Extensions\NinjaForms\Providers\PaymentActionProvider;
use Siren\WordPress\Extensions\NinjaForms\Services\NinjaFormsOpportunityService;

class SaleTriggeredTransformer
{
    protected NinjaFormsOpportunityService $opportunityService;
    protected PaymentActionProvider $paymentActionProvider;
    protected SubToTransactionDetailsFactory $detailsFactory;
    protected NinjaFormsFieldIdAdapter $fieldIdAdapter;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;

    public function __construct(
        NinjaFormsOpportunityService   $opportunityService,
        PaymentActionProvider          $paymentActionProvider,
        SubToTransactionDetailsFactory $detailsFactory,
        NinjaFormsFieldIdAdapter       $fieldIdAdapter,
        MappingDatastore               $mappings,
        LoggerStrategy                 $loggerStrategy
    )
    {
        $this->opportunityService = $opportunityService;
        $this->paymentActionProvider = $paymentActionProvider;
        $this->detailsFactory = $detailsFactory;
        $this->fieldIdAdapter = $fieldIdAdapter;
        $this->mappings = $mappings;
        $this->logger = $loggerStrategy;
    }

    /**
     * Check whether a submission has already been processed as a transaction.
     *
     * @param int $subId
     *
     * @return bool
     */
    protected function subHasTransaction(int $subId): bool
    {
        try {
            $this->mappings->getByExternalId($subId, 'nf_form', 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
            // Sub not found in mappings - expected for new submissions.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Build a SaleTriggered event for a Ninja Forms submission, or null if it is not a sale.
     *
     * @param int|string $subId The Ninja Forms submission ID (from ninja_forms_save_sub).
     *
     * @return SaleTriggered|null
     */
    public function getSaleTriggeredEvent($subId): ?SaleTriggered
    {
        $subId = (int)$subId;
        if (!$subId) {
            return null;
        }

        $sub = Ninja_Forms()->form()->get_sub($subId);
        if (!$sub) {
            return null;
        }

        $formId = (int)$sub->get_form_id();
        $actions = Ninja_Forms()->form($formId)->get_actions();

        // Only forms with an active payment action are sales.
        $paymentActionSettings = $this->paymentActionProvider->getPaymentActionSettings($actions);
        if ($paymentActionSettings === null) {
            return null;
        }

        // Find who to credit.
        $user = $sub->get_user();
        $userId = ($user && isset($user->ID)) ? (int)$user->ID : null;

        $opportunity = $this->opportunityService->locateOpportunity($userId);
        if (!$opportunity) {
            return null;
        }

        // Don't trigger a sale if the submission has already been processed.
        if ($this->subHasTransaction($subId)) {
            return null;
        }

        $transactionDetails = $this->detailsFactory->toArray($sub, $paymentActionSettings);

        // Only trigger if there are actual transaction details.
        if (empty($transactionDetails)) {
            return null;
        }

        return new SaleTriggered(
            $opportunity->getId(),
            $transactionDetails,
            'nf',
            $this->fieldIdAdapter->toString($formId, $subId),
            'nf_form'
        );
    }
}
