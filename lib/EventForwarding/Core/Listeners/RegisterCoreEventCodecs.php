<?php

namespace Siren\EventForwarding\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\EventForwarding\Core\Codecs\CouponAppliedCodec;
use Siren\EventForwarding\Core\Codecs\LeadTriggeredCodec;
use Siren\EventForwarding\Core\Codecs\OrderDiscountsDetectedCodec;
use Siren\EventForwarding\Core\Codecs\OrderDiscountsReversedCodec;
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
        RenewalTriggeredCodec::class,
        LeadTriggeredCodec::class,
        CouponAppliedCodec::class,
        StudentCompletedLessonCodec::class,
        StudentCompletedCourseCodec::class,
        OrderDiscountsDetectedCodec::class,
        OrderDiscountsReversedCodec::class,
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
