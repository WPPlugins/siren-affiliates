<?php

namespace Siren\WordPress\Extensions\GravityForms\Transformers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsFormService;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsOpportunityService;

class LeadTriggeredTransformer
{
    protected GravityFormsOpportunityService $opportunityService;
    protected GravityFormsFormService $formService;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected GravityFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        GravityFormsOpportunityService $opportunityService,
        GravityFormsFormService        $formService,
        GravityFormsFieldIdAdapter     $fieldIdAdapter,
        MappingDatastore               $mappings,
        LoggerStrategy                 $loggerStrategy
    )
    {
        $this->opportunityService = $opportunityService;
        $this->formService = $formService;
        $this->fieldIdAdapter = $fieldIdAdapter;
        $this->logger = $loggerStrategy;
        $this->mappings = $mappings;
    }

    /**
     * Check whether entry has already been processed as a lead.
     *
     * @param int $entryId
     *
     * @return bool
     */
    protected function entryHasLead(int $entryId): bool
    {
        try {
            $this->mappings->getByExternalId($entryId, 'gf_form', 'lead');
            return true;
        } catch (RecordNotFoundException $e) {
            // Entry not found in mappings - this is expected for new entries
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        return false;
    }

    /**
     * Initialize LeadTriggered event for a valid opportunity.
     *
     * @param array $entry The Gravity Forms entry.
     * @param array $form The Gravity Forms form.
     *
     * @return LeadTriggered|null
     */
    public function getLeadTriggeredEvent(array $entry, array $form): ?LeadTriggered
    {
        // Only process entries from forms WITHOUT e-commerce fields
        if ($this->formService->hasEcommerceFields($form)) {
            return null;
        }

        $entryId = (int)($entry['id'] ?? 0);
        $formId = (int)($form['id'] ?? 0);

        if (!$entryId || !$formId) {
            return null;
        }

        $opportunity = $this->opportunityService->locateOpportunity($entry);
        if (!$opportunity) {
            return null;
        }

        // Don't trigger a lead if the entry has already been processed
        if ($this->entryHasLead($entryId)) {
            return null;
        }

        return new LeadTriggered(
            $opportunity->getId(),
            'gf',
            $this->fieldIdAdapter->toString($formId, $entryId),
            'gf_form'
        );
    }
}
