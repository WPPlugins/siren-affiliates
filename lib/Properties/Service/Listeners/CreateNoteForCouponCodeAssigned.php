<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\CouponCodeAssigned;
use Throwable;

/**
 * Records a collaborator gaining a store's coupon code.
 *
 * Links the collaborator and, when the code belongs to one, the Property, so
 * the note shows in both feeds. The code and the store's name are stored
 * with the note. A coupon code is what shoppers type at checkout, not a
 * secret.
 *
 * @see \Siren\Properties\Core\Events\CouponCodeAssigned
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<CouponCodeAssigned>
 */
class CreateNoteForCouponCodeAssigned implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CouponCodeAssigned $event
     */
    public function handle(Event $event): void
    {
        $sources = [['sourceId' => $event->collaboratorId, 'sourceType' => 'collaborator']];

        if ($event->propertyId !== null) {
            $sources[] = ['sourceId' => $event->propertyId, 'sourceType' => 'property'];
        }

        if ($event->couponId !== null) {
            $sources[] = ['sourceId' => $event->couponId, 'sourceType' => 'coupon'];
        }

        try {
            $this->noteCreateService->createNote(
                $event->propertyId !== null
                    ? RegisterPropertyActivityNoteBlueprints::COUPON_ASSIGNED
                    : RegisterPropertyActivityNoteBlueprints::COUPON_ASSIGNED_TO_SOURCE,
                'collaborator',
                $event->collaboratorId,
                $sources,
                ['couponCode' => $event->code, 'integration' => $event->sourceLabel]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
