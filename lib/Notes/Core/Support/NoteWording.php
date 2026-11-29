<?php

namespace Siren\Notes\Core\Support;

use Siren\Commerce\Models\RefundDetails;

/**
 * The wording a note's blueprint adds from the details stored with its note
 * ({@see NoteDetails}).
 *
 * A note written before a detail was kept has no such detail, so each method
 * returns nothing for it, and the note reads as it did before instead of
 * showing an empty placeholder.
 */
final class NoteWording
{
    /**
     * @param array<string, mixed> $data What the note's linked records and stored details supply.
     */
    public function __construct(private readonly array $data)
    {
    }

    /**
     * " by {memberEmail}" when the note names who acted, or nothing.
     */
    public function by(): string
    {
        return $this->has('memberEmail') ? ' by {memberEmail}' : '';
    }

    /**
     * A closing sentence such as " Linked by {memberEmail}." for a note that
     * already ends in a sentence, or nothing when the note names no one.
     */
    public function closingBy(string $verb): string
    {
        return $this->has('memberEmail') ? ' ' . $verb . ' by {memberEmail}.' : '';
    }

    /**
     * How a conversion came to be approved: " automatically, because
     * auto-approve is on for {programName}" when the program's setting
     * approved it, " on Siren Cloud" when Siren Cloud did and this site heard
     * of it, or else who approved it ({@see by()}).
     */
    public function approvedHow(): string
    {
        return match ($this->data['why'] ?? null) {
            'auto_approve' => ' automatically, because auto-approve is on for {programName}',
            'cloud' => ' on Siren Cloud',
            default => $this->by(),
        };
    }

    /**
     * How a conversion came to be rejected: " on Siren Cloud" when Siren
     * Cloud rejected it and this site heard of it, or else who rejected it
     * ({@see by()}).
     */
    public function rejectedHow(): string
    {
        return ($this->data['why'] ?? null) === 'cloud' ? ' on Siren Cloud' : $this->by();
    }

    /**
     * Why an obligation's status changed, when the note knows it from the
     * conversion it belongs to, or nothing. A note that gives a reason names
     * no one, because the reason says what moved it.
     */
    public function obligationBecause(): string
    {
        return match ($this->data['why'] ?? null) {
            'conversion_rejected' => ', because {conversionName} was rejected',
            'conversion_approved' => ', because {conversionName} was approved',
            'conversion_pending' => ', because {conversionName} was moved back to pending',
            'collaborator_never_active' => '. Cancelled because {collaboratorName} was never made active.',
            default => $this->by(),
        };
    }

    /**
     * " from {previousStatus} to {newStatus}" when both are known,
     * " to {newStatus}" when only the new one is, and nothing for a note
     * written before statuses were kept.
     */
    public function statusChange(): string
    {
        if (!$this->has('newStatus')) {
            return '';
        }

        return $this->has('previousStatus') ? ' from {previousStatus} to {newStatus}' : ' to {newStatus}';
    }

    /**
     * What a program group did with a conversion: "Program A won transaction
     * #12 in Summer Group, because the group pays one program for each
     * conversion and it puts the oldest engagement first. Lost to it: B and 2
     * more." A note with no details reads as the first version of this note did.
     */
    public function programGroupWin(): string
    {
        if (!$this->has('winnerName')) {
            return 'Program {programName} won attribution for {transactionName}';
        }

        $subject = $this->has('subject') ? '{subject}' : '{transactionName}';
        $group = $this->has('groupName') ? ' in {groupName}' : '';
        $rule = match ($this->data['rule'] ?? null) {
            'oldest' => ' and it puts the oldest engagement first',
            'newest' => ' and it puts the newest engagement first',
            default => '',
        };

        if ($this->has('losers')) {
            $lost = 'Lost to it: {losers}' . ($this->has('more') ? ' and {more} more' : '') . '.';
        } else {
            $lost = $this->has('more') ? 'Lost to it: {more} programs.' : '';
        }

        return trim('Program {winnerName} won ' . $subject . $group . ', because the group pays one program for each conversion' . $rule . '. ' . $lost);
    }

    /**
     * What the end of an order did to a conversion, by the status the
     * conversion held just before.
     *
     *  - Pending: it was cancelled before anyone approved it.
     *  - Approved or complete: it was approved, so the order's end reversed it.
     *  - Rejected: nothing changed, since it was rejected already.
     *
     * A note written before the status was kept, or one with any other
     * status, reads the wording that is true either way. How the order ended
     * comes from its sale when the note is shown ({@see endedWord()}), because
     * the conversion's own event does not say.
     */
    public function conversionCancelledWithOrder(): string
    {
        $ended = $this->endedWord();
        $why = 'because the order ' . $ended;

        return match ($this->data['previousStatus'] ?? null) {
            'pending' => '{conversionName} cancelled before approval, ' . $why,
            'approved', 'complete' => '{conversionName} reversed after approval, ' . $why,
            'rejected' => '{conversionName} was already rejected when the order ' . $ended,
            default => '{conversionName} cancelled ' . $why,
        };
    }

    /**
     * How an order ended, by the kind stored with the note. A note with no
     * kind says only that the order ended.
     */
    public function orderEnded(): string
    {
        return match ($this->kind()) {
            RefundDetails::KIND_REFUND => '{transactionName} was refunded',
            RefundDetails::KIND_CANCELLED => '{transactionName} was cancelled',
            RefundDetails::KIND_VOIDED => '{transactionName} was voided',
            default => 'Order ended for {transactionName}',
        };
    }

    /**
     * What Siren wrote on a transaction once nothing was left of its order.
     *
     * A note with no kind keeps the platform's refund id when it stored one,
     * as a note written before kinds were kept did.
     */
    public function wholeRefundRecorded(): string
    {
        $recorded = '{refundAmount} against {transactionName} and took back {refundLines}.';

        return match ($this->kind()) {
            RefundDetails::KIND_REFUND => 'Siren recorded {refundId} for {refundAmount} on {transactionName}. It refunds the whole order and gives back {refundLines}.',
            RefundDetails::KIND_CANCELLED => 'The order was cancelled, so Siren recorded ' . $recorded,
            RefundDetails::KIND_VOIDED => 'The order was voided, so Siren recorded ' . $recorded,
            default => 'The order ended, so Siren recorded ' . ($this->namesPlatformRefund() ? '{refundId} for ' : '') . $recorded,
        };
    }

    /**
     * An order that ended after its rewards were in a sent payout. A note with
     * no kind that stored the platform's refund id still names that refund.
     */
    public function orderEndedAfterPayout(): string
    {
        $named = 'Siren recorded {refundId} on {transactionName} after obligation {paidIds} was paid {paidWhere}, so it left those rewards as they are.';
        $after = ' after obligation {paidIds} was paid {paidWhere}, so Siren left those rewards as they are.';

        return match ($this->kind()) {
            RefundDetails::KIND_REFUND => $named,
            RefundDetails::KIND_CANCELLED => '{transactionName} was cancelled' . $after,
            RefundDetails::KIND_VOIDED => '{transactionName} was voided' . $after,
            default => $this->namesPlatformRefund() ? $named : 'Order ended for {transactionName}' . $after,
        };
    }

    /**
     * Whether the note stored a refund id the platform gave. One with no id
     * reads `a refund with no id from the platform`, which says nothing here.
     */
    private function namesPlatformRefund(): bool
    {
        return $this->has('refundId') && str_starts_with((string) $this->data['refundId'], 'refund ');
    }

    /**
     * How the order ended, as the end of a sentence about it. `orderEnd` comes
     * from the note's linked sale. Without one the order only ended.
     */
    private function endedWord(): string
    {
        return match ($this->data['orderEnd'] ?? null) {
            RefundDetails::KIND_REFUND => 'was refunded',
            RefundDetails::KIND_CANCELLED => 'was cancelled',
            RefundDetails::KIND_VOIDED => 'was voided',
            default => 'ended',
        };
    }

    private function kind(): ?string
    {
        return $this->has('refundKind') ? (string) $this->data['refundKind'] : null;
    }

    private function has(string $name): bool
    {
        return isset($this->data[$name]) && is_scalar($this->data[$name]) && (string) $this->data[$name] !== '';
    }
}
