<?php

namespace Siren\Notes\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Commerce\Events\CouponApplied;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Conversions\Core\Events\RenewedConversionsAwarded;
use Siren\Engagements\Core\Events\EngagementAwarded;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Fulfillments\Core\Events\FulfillmentCreated;
use Siren\Fulfillments\Core\Events\FulfillmentStatusChanged;
use Siren\Fulfillments\Core\Events\PayoutCreated;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForConversionApproved;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForConversionAwarded;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForConversionRejected;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForConversionRenewed;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForCouponApplied;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementAwarded;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementTriggered;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForFulfillmentCreated;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForFulfillmentStatusChanged;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForManualAttributionRequested;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForObligationCompleted;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForObligationIssued;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForObligationStatusChanged;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRewardHeldForReview;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForOpportunityInvalidated;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutCreated;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForPayoutPaid;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRefundAfterPayout;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRefundNotRecorded;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRefundRecorded;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRefundTriggered;
use Siren\Notes\Engine\Service\Listeners\CreateNotesForObligationsRecalculated;
use Siren\Obligations\Core\Events\ObligationsRecalculated;
use Siren\Transactions\Core\Events\RefundNotRecorded;
use Siren\Transactions\Core\Events\RefundRecorded;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForRenewedConversionsAwarded;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Core\Events\RewardHeldForReview;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;
use Siren\Opportunities\Core\Events\OpportunityCreated;
use Siren\Incentives\Core\Events\EngagementLeftOutOfSale;
use Siren\Incentives\Core\Events\DistributorSaleRulesUnchecked;
use Siren\Incentives\Core\Events\SaleRulesUnchecked;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForEngagementLeftOutOfSale;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForDistributorSaleRulesUnchecked;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForSaleRulesUnchecked;
use Siren\Notes\Engine\Service\Listeners\CreateNoteForOpportunityCreated;

/**
 * The Notes engine's Service half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ObligationIssued::class => CreateNoteForObligationIssued::class,
            ObligationCompleted::class => CreateNoteForObligationCompleted::class,
            ConversionsAwarded::class => CreateNoteForConversionAwarded::class,
            ConversionApproved::class => CreateNoteForConversionApproved::class,
            ConversionRejected::class => CreateNoteForConversionRejected::class,
            PayoutCreated::class => CreateNoteForPayoutCreated::class,
            PayoutPaid::class => CreateNoteForPayoutPaid::class,
            FulfillmentCreated::class => CreateNoteForFulfillmentCreated::class,
            FulfillmentStatusChanged::class => CreateNoteForFulfillmentStatusChanged::class,
            OpportunityInvalidated::class => CreateNoteForOpportunityInvalidated::class,
            OpportunityCreated::class => CreateNoteForOpportunityCreated::class,
            ManualAttributionRequested::class => CreateNoteForManualAttributionRequested::class,
            ConversionRenewed::class => CreateNoteForConversionRenewed::class,
            RenewedConversionsAwarded::class => CreateNoteForRenewedConversionsAwarded::class,
            EngagementAwarded::class => CreateNoteForEngagementAwarded::class,
            EngagementsTriggered::class => CreateNoteForEngagementTriggered::class,
            RefundTriggered::class => CreateNoteForRefundTriggered::class,
            // A refund is noted when it is written on its transaction, with
            // what it gave back, and again on each reward it changed.
            RefundRecorded::class => [CreateNoteForRefundRecorded::class, CreateNoteForRefundAfterPayout::class],
            RefundNotRecorded::class => CreateNoteForRefundNotRecorded::class,
            ObligationsRecalculated::class => CreateNotesForObligationsRecalculated::class,
            CouponApplied::class => CreateNoteForCouponApplied::class,
            ObligationStatusChanged::class => CreateNoteForObligationStatusChanged::class,
            RewardHeldForReview::class => CreateNoteForRewardHeldForReview::class,
            EngagementLeftOutOfSale::class => CreateNoteForEngagementLeftOutOfSale::class,
            SaleRulesUnchecked::class => CreateNoteForSaleRulesUnchecked::class,
            DistributorSaleRulesUnchecked::class => CreateNoteForDistributorSaleRulesUnchecked::class,
        ];
    }
}
