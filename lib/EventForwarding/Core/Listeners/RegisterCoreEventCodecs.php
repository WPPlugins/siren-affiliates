<?php

namespace Siren\EventForwarding\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Codecs\CouponAppliedCodec;
use Siren\EventForwarding\Core\Codecs\CustomerCreatedCodec;
use Siren\EventForwarding\Core\Codecs\CustomerDeletedCodec;
use Siren\EventForwarding\Core\Codecs\CustomerIdentifiedCodec;
use Siren\EventForwarding\Core\Codecs\CustomerUpdatedCodec;
use Siren\EventForwarding\Core\Codecs\LeadTriggeredCodec;
use Siren\EventForwarding\Core\Codecs\OrderDiscountsDetectedCodec;
use Siren\EventForwarding\Core\Codecs\OrderDiscountsReversedCodec;
use Siren\EventForwarding\Core\Codecs\ProductCreatedCodec;
use Siren\EventForwarding\Core\Codecs\ProductDeletedCodec;
use Siren\EventForwarding\Core\Codecs\ProductsImportedCodec;
use Siren\EventForwarding\Core\Codecs\ProductUpdatedCodec;
use Siren\EventForwarding\Core\Codecs\RefundTriggeredCodec;
use Siren\EventForwarding\Core\Codecs\RenewalTriggeredCodec;
use Siren\EventForwarding\Core\Codecs\SaleTriggeredCodec;
use Siren\EventForwarding\Core\Codecs\StudentCompletedCourseCodec;
use Siren\EventForwarding\Core\Codecs\StudentCompletedLessonCodec;
use Siren\EventForwarding\Core\Codecs\TransactionCompletedCodec;
use Siren\EventForwarding\Core\Events\EventCodecRegistryInitiated;

/**
 * Registers the wire format of every Siren event the WordPress integrations
 * raise and Siren's engine acts on.
 *
 * @implements CanHandle<EventCodecRegistryInitiated>
 */
class RegisterCoreEventCodecs implements CanHandle
{
    /**
     * The codec classes this listener registers.
     */
    public const CODECS = [
        SaleTriggeredCodec::class,
        TransactionCompletedCodec::class,
        RefundTriggeredCodec::class,
        // A refund of part of an order, which Siren Cloud writes on the
        // transaction before it works the rewards out again.
        \Siren\EventForwarding\Core\Codecs\PartialRefundReceivedCodec::class,
        RenewalTriggeredCodec::class,
        LeadTriggeredCodec::class,
        // A referred visitor reading a blog post, which credits its author.
        \Siren\EventForwarding\Core\Codecs\BlogPostVisitedCodec::class,
        CouponAppliedCodec::class,
        StudentCompletedLessonCodec::class,
        StudentCompletedCourseCodec::class,
        OrderDiscountsDetectedCodec::class,
        OrderDiscountsReversedCodec::class,
        CustomerIdentifiedCodec::class,
        \Siren\EventForwarding\Core\Codecs\EarlierSaleCustomerIdentifiedCodec::class,
        // A moved store's refunds from before Siren wrote refund lines.
        \Siren\EventForwarding\Core\Codecs\EarlierOrderRefundsFoundCodec::class,
        \Siren\EventForwarding\Core\Codecs\EarlierSaleCouponsIdentifiedCodec::class,
        // The variations an earlier order's lines sold, so Siren Cloud moves
        // the moved sale's lines to them.
        \Siren\EventForwarding\Core\Codecs\SaleLineVariationsIdentifiedCodec::class,
        CustomerCreatedCodec::class,
        CustomerUpdatedCodec::class,
        CustomerDeletedCodec::class,
        // A store's coupon saves, renames, deletes and imported pages, so
        // Siren Cloud keeps a connected site's coupon records.
        \Siren\EventForwarding\Core\Codecs\CouponCreatedCodec::class,
        \Siren\EventForwarding\Core\Codecs\CouponUpdatedCodec::class,
        \Siren\EventForwarding\Core\Codecs\CouponDeletedCodec::class,
        \Siren\EventForwarding\Core\Codecs\CouponsImportedCodec::class,
        ProductCreatedCodec::class,
        ProductUpdatedCodec::class,
        ProductDeletedCodec::class,
        ProductsImportedCodec::class,
    ];

    /**
     * @param EventCodecRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach (self::CODECS as $codecClass) {
            $event->addCodec($codecClass);
        }
    }
}
