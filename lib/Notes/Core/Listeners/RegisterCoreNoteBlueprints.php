<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

class RegisterCoreNoteBlueprints implements CanHandle
{
    /**
     * Registers core note blueprint templates for all standard Siren lifecycle events.
     *
     * Each handler receives a data array and returns a template string with {placeholder} tokens.
     * Placeholders are resolved at display time by NoteBlueprintProvider using source entity data.
     *
     * @param Event $event
     * @return void
     * @see \Siren\Notes\Core\Datastores\NoteBlueprintProvider::processNoteContent()
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof NoteBlueprintRegistryInitiated) {
            return;
        }

        // Obligation lifecycle
        $event->addNote('obligation_issued', fn(array $data) => 'Obligation #{obligationId} issued for {collaboratorName}');
        $event->addNote('obligation_completed', fn(array $data) => 'Obligation #{obligationId} completed in payout #{payoutId}');

        // Conversion lifecycle
        $event->addNote('conversion_awarded', fn(array $data) => 'Conversion #{conversionId} awarded — {conversionType}');
        $event->addNote('conversion_approved', fn(array $data) => 'Conversion #{conversionId} approved');
        $event->addNote('conversion_rejected', fn(array $data) => 'Conversion #{conversionId} rejected');

        // Payout lifecycle
        $event->addNote('payout_created', fn(array $data) => 'Payout #{payoutId} created for {collaboratorName}');
        $event->addNote('payout_paid', fn(array $data) => 'Payout #{payoutId} marked as paid');

        // Fulfillment lifecycle
        $event->addNote('fulfillment_created', fn(array $data) => 'Fulfillment #{fulfillmentId} created');
        $event->addNote('fulfillment_status_changed', fn(array $data) => 'Fulfillment #{fulfillmentId} status changed to {newStatus}');

        // Collaborator lifecycle
        $event->addNote('collaborator_account_ready', fn(array $data) => 'Collaborator account activated');
        $event->addNote('collaborator_submission_complete', fn(array $data) => 'Application submitted via {source}');
        $event->addNote('collaborator_added_to_program', fn(array $data) => '{collaboratorName} added to {programName}');
        $event->addNote('collaborator_removed_from_program', fn(array $data) => '{collaboratorName} removed from {programName}');

        // Opportunity lifecycle
        $event->addNote('opportunity_invalidated', fn(array $data) => 'Opportunity #{opportunityId} invalidated');

        // Manual attribution
        $event->addNote('manual_attribution_requested', fn(array $data) => 'Transaction #{transactionId} manually attributed to {collaboratorName}');

        // Program group competition
        $event->addNote('program_group_conversion_triggered', fn(array $data) => 'Program {programName} won attribution for transaction #{transactionId}');

        // Renewal lifecycle
        $event->addNote('conversion_renewed', fn(array $data) => 'Conversion renewed from transaction #{transactionId} ({conversionType})');
        $event->addNote('renewed_conversions_awarded', fn(array $data) => 'Renewed conversion #{conversionId} awarded for {programName}');

        // Engagement lifecycle
        $event->addNote('engagement_awarded', fn(array $data) => 'Engagement #{engagementId} awarded to {collaboratorName}');

        // Commerce events
        $event->addNote('refund_triggered', fn(array $data) => 'Refund triggered for transaction #{transactionId}');
        $event->addNote('partial_refund_received', fn(array $data) => 'Partial refund received for transaction #{transactionId}. The commission was left in place.');
        $event->addNote('coupon_applied', fn(array $data) => 'Coupon "{couponCode}" applied to opportunity #{opportunityId}');

        // Distribution lifecycle
        $event->addNote('allocation_completed', fn(array $data) => 'Allocation completed for obligation #{obligationId} (distribution #{distributionId})');
        $event->addNote('distribution_completed', fn(array $data) => 'Distribution #{distributionId} completed (status: {distributionStatus})');

        // Organization lifecycle
        $event->addNote('org_created', fn(array $data) => 'Organization {orgName} created');
    }
}