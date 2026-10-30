<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\CouponApplied;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a coupon code is applied to an opportunity.
 *
 * Captures the opportunity as the note source. The coupon code itself is recorded
 * via the blueprint key for downstream rendering.
 *
 * @see \Siren\Commerce\Events\CouponApplied
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForCouponApplied implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CouponApplied $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $opportunity = $event->getOpportunity();

        $sources = [
            ['sourceId' => $opportunity->getId(), 'sourceType' => 'opportunity'],
        ];

        try {
            $this->noteCreateService->createNote(
                'coupon_applied',
                'opportunity',
                $opportunity->getId(),
                $sources,
                // The code fills the note's {couponCode}, which no linked
                // record holds.
                ['couponCode' => $event->getCode()]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
