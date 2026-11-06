<?php

namespace Siren\WordPress\Extensions\NinjaForms\Transformers;

use Siren\Commerce\Events\LeadTriggered;
use Siren\WordPress\Extensions\NinjaForms\Adapters\NinjaFormsFieldIdAdapter;
use Siren\WordPress\Extensions\NinjaForms\Providers\PaymentActionProvider;
use Siren\WordPress\Extensions\NinjaForms\Services\NinjaFormsOpportunityService;

class LeadTriggeredTransformer
{
    protected NinjaFormsOpportunityService $opportunityService;
    protected PaymentActionProvider $paymentActionProvider;
    protected NinjaFormsFieldIdAdapter $fieldIdAdapter;

    public function __construct(
        NinjaFormsOpportunityService $opportunityService,
        PaymentActionProvider        $paymentActionProvider,
        NinjaFormsFieldIdAdapter     $fieldIdAdapter
    )
    {
        $this->opportunityService = $opportunityService;
        $this->paymentActionProvider = $paymentActionProvider;
        $this->fieldIdAdapter = $fieldIdAdapter;
    }

    /**
     * Build a LeadTriggered event for a Ninja Forms submission, or null if it is not a lead.
     *
     * @param int|string $subId The Ninja Forms submission ID (from ninja_forms_save_sub).
     *
     * @return LeadTriggered|null
     */
    public function getLeadTriggeredEvent($subId): ?LeadTriggered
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

        // Only forms WITHOUT an active payment action are leads.
        if ($this->paymentActionProvider->hasPaymentAction($actions)) {
            return null;
        }

        // Find who to credit.
        $user = $sub->get_user();
        $userId = ($user && isset($user->ID)) ? (int)$user->ID : null;

        $opportunity = $this->opportunityService->locateOpportunity($userId);
        if (!$opportunity) {
            return null;
        }

        return new LeadTriggered(
            $opportunity->getId(),
            'nf',
            $this->fieldIdAdapter->toString($formId, $subId),
            'nf_form'
        );
    }
}
