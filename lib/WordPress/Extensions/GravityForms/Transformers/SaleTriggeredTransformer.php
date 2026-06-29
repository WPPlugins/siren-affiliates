<?php

namespace Siren\WordPress\Extensions\GravityForms\Transformers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Extensions\GravityForms\Adapters\EntryToTransactionDetailsAdapter;
use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsFormService;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsOpportunityService;

class SaleTriggeredTransformer
{
    protected GravityFormsOpportunityService $opportunityService;
    protected GravityFormsFormService $formService;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected EntryToTransactionDetailsAdapter $detailsAdapter;
    protected GravityFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        GravityFormsOpportunityService   $opportunityService,
        GravityFormsFormService          $formService,
        EntryToTransactionDetailsAdapter $adapter,
        GravityFormsFieldIdAdapter       $fieldIdAdapter,
        MappingDatastore                 $mappings,
        LoggerStrategy                   $loggerStrategy
    )
    {
        $this->opportunityService = $opportunityService;
        $this->formService = $formService;
        $this->detailsAdapter = $adapter;
        $this->fieldIdAdapter = $fieldIdAdapter;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
    }

    /**
     * Check whether entry has already been processed as a transaction.
     *
     * @param int $entryId
     *
     * @return bool
     */
    protected function entryHasTransaction(int $entryId): bool
    {
        try {
            $this->mappings->getByExternalId($entryId, 'gf_form', 'transaction');
            return true;
        } catch (RecordNotFoundException $e) {
            // Entry not found in mappings - this is expected for new entries
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Initialize SaleTriggeredEvent for a valid opportunity.
     *
     * @param array $entry The Gravity Forms entry.
     * @param array $form The Gravity Forms form.
     *
     * @return SaleTriggered|null
     */
    public function getSaleTriggeredEvent(array $entry, array $form): ?SaleTriggered
    {
        // Only process entries from forms with e-commerce fields
        if (!$this->formService->hasEcommerceFields($form)) {
            return null;
        }

        $entryId = (int)($entry['id'] ?? 0);
        if (!$entryId) {
            return null;
        }

        $opportunity = $this->opportunityService->locateOpportunity($entry);
        if (!$opportunity) {
            return null;
        }

        // Don't trigger a sale if the entry has already been processed
        if ($this->entryHasTransaction($entryId)) {
            return null;
        }

        $transactionDetails = $this->detailsAdapter->toArray($entry, $form);

        // Only trigger if there are actual transaction details
        if (empty($transactionDetails)) {
            return null;
        }

        return new SaleTriggered(
            $opportunity->getId(),
            $transactionDetails,
            'gf',
            $this->fieldIdAdapter->toString($form['id'], $entryId),
            'gf_form'
        );
    }
}
