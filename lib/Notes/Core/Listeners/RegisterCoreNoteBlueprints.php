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
        // A reward the engine held for an admin's review. See
        // CreateNoteForRewardHeldForReview.
        $event->addNote('reward_held_for_currency_review', fn(array $data) => 'Obligation #{obligationId} is held for review. Transaction #{transactionId} is in {saleCurrency} and {programName} pays in {programCurrency}. Siren does not convert currencies, so the reward reads the sale at face value. Approve or reject conversion #{conversionId} to settle it.');
        $event->addNote('reward_held_for_review', fn(array $data) => 'Obligation #{obligationId} is held for review. Approve or reject conversion #{conversionId} to settle it.');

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
        $event->addNote('collaborator_added_to_distributor', fn(array $data) => '{collaboratorName} added to {distributorName}');

        // Opportunity lifecycle
        $event->addNote('opportunity_created', fn(array $data) => 'Opportunity #{opportunityId} created');
        $event->addNote('opportunity_invalidated', fn(array $data) => 'Opportunity #{opportunityId} invalidated');

        // Manual attribution
        $event->addNote('manual_attribution_requested', fn(array $data) => 'Transaction #{transactionId} manually attributed to {collaboratorName}');

        // Program group competition
        $event->addNote('program_group_conversion_triggered', fn(array $data) => 'Program {programName} won attribution for transaction #{transactionId}');

        // Renewal lifecycle
        $event->addNote('conversion_renewed', fn(array $data) => 'Conversion renewed from transaction #{transactionId} ({conversionType})');
        $event->addNote('renewed_conversions_awarded', fn(array $data) => 'Renewed conversion #{conversionId} awarded for {programName}');

        // Engagement lifecycle
        $event->addNote('engagement_triggered', fn(array $data) => 'Engagement #{engagementId} recorded for {collaboratorName} in {programName}');
        $event->addNote('engagement_awarded', fn(array $data) => 'Engagement #{engagementId} awarded to {collaboratorName}');

        // Commerce events
        $event->addNote('refund_triggered', fn(array $data) => 'Refund triggered for transaction #{transactionId}');
        // Written before partial refunds adjusted rewards. Kept so those
        // older notes still read as they did when they were written.
        $event->addNote('partial_refund_received', fn(array $data) => 'Partial refund received for transaction #{transactionId}. The commission was left in place.');
        // A refund written on its transaction as refund lines. See
        // CreateNoteForRefundRecorded and CreateNoteForRefundNotRecorded.
        $event->addNote('refund_recorded_partial', fn(array $data) => 'Siren recorded {refundId} for {refundAmount} on transaction #{transactionId}. It refunds part of the order and gives back {refundLines}.');
        $event->addNote('refund_recorded_whole', fn(array $data) => 'Siren recorded {refundId} for {refundAmount} on transaction #{transactionId}. It refunds the whole order and gives back {refundLines}.');
        $event->addNote('refund_not_recorded_amount_unknown', fn(array $data) => 'Siren received {refundId} for part of transaction #{transactionId}, but it did not say how much was refunded, so Siren changed nothing.');
        $event->addNote('refund_not_recorded_nothing_left', fn(array $data) => 'Siren received {refundId} for part of transaction #{transactionId}, but the order had nothing left to refund, so Siren changed nothing.');
        // Rewards worked out again after a refund of part of a sale. See
        // CreateNotesForObligationsRecalculated and CreateNoteForRefundAfterPayout.
        $event->addNote('obligation_superseded_after_refund', fn(array $data) => 'Siren rejected obligation #{obligationId} because {refundId} on {changeDate} gave back part of transaction #{transactionId}. Obligation #{replacementId} replaces it.');
        $event->addNote('obligation_superseded_after_refund_without_replacement', fn(array $data) => 'Siren rejected obligation #{obligationId} because {refundId} on {changeDate} gave back part of transaction #{transactionId}. Nothing replaces it, because the reward now comes to nothing.');
        $event->addNote('obligation_supersedes_after_refund', fn(array $data) => 'Obligation #{obligationId} replaces obligation #{supersededId}, which Siren rejected because {refundId} on {changeDate} gave back part of transaction #{transactionId}.');
        $event->addNote('obligations_recalculated_after_refund', fn(array $data) => 'Siren recalculated the rewards on transaction #{transactionId} after {refundId}. It rejected obligation {rejectedIds} and created obligation {createdIds} in their place.');
        $event->addNote('obligations_rejected_after_refund', fn(array $data) => 'Siren recalculated the rewards on transaction #{transactionId} after {refundId}. It rejected obligation {rejectedIds} and created none in their place, because the rewards now come to nothing.');
        $event->addNote('obligations_unchanged_after_refund', fn(array $data) => 'Siren recalculated the rewards on transaction #{transactionId} after {refundId}. The rewards in obligation {unchangedIds} came to the same amounts, so Siren left them as they are.');
        $event->addNote('refund_after_payout', fn(array $data) => 'Siren recorded {refundId} on transaction #{transactionId} after obligation {paidIds} was paid {paidWhere}, so it left those rewards as they are.');
        $event->addNote('coupon_applied', fn(array $data) => 'Coupon "{couponCode}" applied to opportunity #{opportunityId}');

        // Distribution lifecycle
        $event->addNote('allocation_completed', fn(array $data) => 'Allocation completed for obligation #{obligationId} (distribution #{distributionId})');
        $event->addNote('distribution_completed', fn(array $data) => 'Distribution #{distributionId} completed (status: {distributionStatus})');

        // Organization lifecycle
        $event->addNote('org_created', fn(array $data) => 'Organization {orgName} created');
        // Both names are kept with the note. See CreateNoteForOrgRenamed.
        $event->addNote('org_renamed', fn(array $data) => 'Organization renamed from "{previousName}" to "{newName}" by {memberEmail}');
        $event->addNote('org_slug_changed', fn(array $data) => 'Organization slug changed from "{previousSlug}" to "{newSlug}" by {memberEmail}');
    }
}
