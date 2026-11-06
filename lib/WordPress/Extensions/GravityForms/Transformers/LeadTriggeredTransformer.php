<?php

namespace Siren\WordPress\Extensions\GravityForms\Transformers;

use Siren\Commerce\Events\LeadTriggered;
use Siren\WordPress\Extensions\GravityForms\Adapters\GravityFormsFieldIdAdapter;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsFormService;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsOpportunityService;

class LeadTriggeredTransformer
{
    protected GravityFormsOpportunityService $opportunityService;
    protected GravityFormsFormService $formService;
    protected GravityFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        GravityFormsOpportunityService $opportunityService,
        GravityFormsFormService        $formService,
        GravityFormsFieldIdAdapter     $fieldIdAdapter
    )
    {
        $this->opportunityService = $opportunityService;
        $this->formService = $formService;
        $this->fieldIdAdapter = $fieldIdAdapter;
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

        return new LeadTriggered(
            $opportunity->getId(),
            'gf',
            $this->fieldIdAdapter->toString($formId, $entryId),
            'gf_form'
        );
    }
}
