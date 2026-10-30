<?php

namespace Siren\Extensions\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class Features
{
    use Enum;

    public const Coupons = 'coupons';
    /** The integration's store has products Siren keeps a record of. */
    public const Products = 'products';
    /** The integration's store has customers Siren keeps a record of. */
    public const Customers = 'customers';
    public const Courses = 'courses';
    public const Lessons = 'lessons';
    public const Posts = 'posts';
    public const Renewals = 'renewals';
    public const Forms = 'forms';
    public const ManualOrdering = 'manual_ordering';
    public const CreditRedemption = 'credit_redemption';
    public const LeadCreated = 'lead_created';
    public const LeadQualified = 'lead_qualified';
    public const LeadDisqualified = 'lead_disqualified';
    public const QuoteSent = 'quote_sent';
    public const DealWon = 'deal_won';
    public const DealCreated = 'deal_created';
    public const DealLost = 'deal_lost';
    public const DealReopened = 'deal_reopened';
    public const DealStageChanged = 'deal_stage_changed';
    public const DealValueChanged = 'deal_value_changed';
    public const DealValueSet = 'deal_value_set';
    public const PriceSubmitted = 'price_submitted';
    public const QuoteCreated = 'quote_created';
    public const QuoteAccepted = 'quote_accepted';
    public const QuoteDeclined = 'quote_declined';
    public const QuoteExpired = 'quote_expired';
    public const ProposalSent = 'proposal_sent';
    public const AppointmentBooked = 'appointment_booked';
    public const AppointmentHeld = 'appointment_held';
    public const AppointmentCanceled = 'appointment_canceled';
    public const AppointmentNoShow = 'appointment_no_show';
    public const ActivityCompleted = 'activity_completed';
}
