<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Support\NoteWording;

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
        $event->addNote('reward_held_for_currency_review', fn(array $data) => 'Obligation #{obligationId} is held for review. {transactionName} is in {saleCurrency} and {programName} pays in {programCurrency}. Siren does not convert currencies, so the reward reads the sale at face value. Approve or reject {conversionName} to settle it.');
        $event->addNote('reward_held_for_review', fn(array $data) => 'Obligation #{obligationId} is held for review. Approve or reject {conversionName} to settle it.');

        // Conversion lifecycle
        $event->addNote('conversion_awarded', fn(array $data) => '{conversionName} awarded ({conversionType})');
        $event->addNote('conversion_approved', fn(array $data) => '{conversionName} approved' . (new NoteWording($data))->approvedHow());
        // A person or a rule rejected the conversion. A refund that cancels
        // one has its own note, so a manager can tell the two apart. Notes
        // written before the split keep this wording for both. The note does
        // not know whether the conversion was approved before, so it says
        // only "rejected" and never "reversed".
        $event->addNote('conversion_rejected', fn(array $data) => '{conversionName} rejected' . (new NoteWording($data))->rejectedHow());
        // The whole order ended. The wording follows the status the conversion held before, when the note kept it.
        $event->addNote('conversion_cancelled_by_refund', fn(array $data) => (new NoteWording($data))->conversionCancelledWithOrder());

        // Payout lifecycle
        $event->addNote('payout_created', fn(array $data) => 'Payout #{payoutId} created for {collaboratorName}' . (new NoteWording($data))->by());
        $event->addNote('payout_paid', fn(array $data) => 'Payout #{payoutId} marked as paid' . (new NoteWording($data))->by());

        // Fulfillment lifecycle
        $event->addNote('fulfillment_created', fn(array $data) => 'Fulfillment #{fulfillmentId} created' . (new NoteWording($data))->by());
        $event->addNote('fulfillment_status_changed', fn(array $data) => 'Fulfillment #{fulfillmentId} status changed' . (new NoteWording($data))->statusChange() . (new NoteWording($data))->by());

        // Collaborator lifecycle
        $event->addNote('collaborator_account_ready', fn(array $data) => 'Collaborator account activated');
        $event->addNote('collaborator_submission_complete', fn(array $data) => 'Application submitted via {source}');
        $event->addNote('collaborator_added_to_program', fn(array $data) => '{collaboratorName} added to {programName}');
        $event->addNote('collaborator_removed_from_program', fn(array $data) => '{collaboratorName} removed from {programName}' . (new NoteWording($data))->by());
        $event->addNote('collaborator_added_to_distributor', fn(array $data) => '{collaboratorName} added to {distributorName}');

        // Opportunity lifecycle
        $event->addNote('opportunity_created', fn(array $data) => 'Opportunity #{opportunityId} created');
        $event->addNote('opportunity_invalidated', fn(array $data) => 'Opportunity #{opportunityId} invalidated');

        // Manual attribution
        $event->addNote('manual_attribution_requested', fn(array $data) => '{transactionName} manually attributed to {collaboratorName}' . (new NoteWording($data))->by());

        // Program group competition
        // A group pays one program for each sale. A note written before the
        // group and the programs that lost were kept has no details, and
        // reads as it did.
        $event->addNote('program_group_conversion_triggered', fn(array $data) => (new NoteWording($data))->programGroupWin());

        // Renewal lifecycle
        $event->addNote('conversion_renewed', fn(array $data) => 'Conversion renewed from {transactionName}');
        $event->addNote('renewed_conversions_awarded', fn(array $data) => 'Renewed {conversionName} awarded');

        // Engagement lifecycle
        $event->addNote('engagement_triggered', fn(array $data) => 'Engagement #{engagementId} recorded for {collaboratorName} in {programName}');
        $event->addNote('engagement_awarded', fn(array $data) => 'Engagement #{engagementId} awarded to {collaboratorName}');

        // Commerce events
        $event->addNote('refund_triggered', fn(array $data) => (new NoteWording($data))->orderEnded());
        // Written before partial refunds adjusted rewards. Kept so those
        // older notes still read as they did when they were written.
        $event->addNote('partial_refund_received', fn(array $data) => 'Partial refund received for {transactionName}. The commission was left in place.');
        // A refund written on its transaction as refund lines. See
        // CreateNoteForRefundRecorded and CreateNoteForRefundNotRecorded.
        $event->addNote('refund_recorded_partial', fn(array $data) => 'Siren recorded {refundId} for {refundAmount} on {transactionName}. It refunds part of the order and gives back {refundLines}.');
        $event->addNote('refund_recorded_whole', fn(array $data) => (new NoteWording($data))->wholeRefundRecorded());
        $event->addNote('refund_not_recorded_amount_unknown', fn(array $data) => 'Siren received {refundId} for part of {transactionName}, but it did not say how much was refunded, so Siren changed nothing.');
        $event->addNote('refund_not_recorded_nothing_left', fn(array $data) => 'Siren received {refundId} for part of {transactionName}, but the order had nothing left to refund, so Siren changed nothing.');
        // Rewards worked out again after a refund of part of a sale. See
        // CreateNotesForObligationsRecalculated and CreateNoteForRefundAfterPayout.
        // The old reward's status becomes rejected, but no one turned it
        // down. It was replaced, or cancelled when it came to nothing. The
        // notes do not keep whether it was approved first, so they never say
        // it was reversed.
        $event->addNote('obligation_superseded_after_refund', fn(array $data) => 'Siren replaced obligation #{obligationId} with obligation #{replacementId}, because {refundId} on {changeDate} gave back part of {transactionName}.');
        $event->addNote('obligation_superseded_after_refund_without_replacement', fn(array $data) => 'Siren cancelled obligation #{obligationId}, because {refundId} on {changeDate} gave back part of {transactionName}. Nothing replaces it, because the reward now comes to nothing.');
        $event->addNote('obligation_supersedes_after_refund', fn(array $data) => 'Obligation #{obligationId} replaces obligation #{supersededId}, because {refundId} on {changeDate} gave back part of {transactionName}.');
        $event->addNote('obligations_recalculated_after_refund', fn(array $data) => 'Siren recalculated the rewards on {transactionName} after {refundId}. It cancelled obligation {rejectedIds} and created obligation {createdIds} in their place.');
        $event->addNote('obligations_rejected_after_refund', fn(array $data) => 'Siren recalculated the rewards on {transactionName} after {refundId}. It cancelled obligation {rejectedIds} and created none in their place, because the rewards now come to nothing.');
        $event->addNote('obligations_unchanged_after_refund', fn(array $data) => 'Siren recalculated the rewards on {transactionName} after {refundId}. The rewards in obligation {unchangedIds} came to the same amounts, so Siren left them as they are.');
        $event->addNote('refund_after_payout', fn(array $data) => (new NoteWording($data))->orderEndedAfterPayout());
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
