<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Core\Events\CouponIdentitySplit;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Throwable;

/**
 * Writes the note for "Split off", linked to both coupons, the Property the
 * store copy belongs to, and the collaborator the coupon it left credits.
 *
 * @implements CanHandle<CouponIdentitySplit>
 */
class CreateNoteForCouponIdentitySplit implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CouponIdentitySplit $event
     */
    public function handle(Event $event): void
    {
        $result = $event->getResult();
        $identity = $result->identity;

        $sources = [
            ['sourceId' => $result->into->getId(), 'sourceType' => 'coupon'],
            ['sourceId' => $result->from->getId(), 'sourceType' => 'coupon'],
        ];

        if ($identity->getPropertyId() !== Fields::EVERY_PROPERTY) {
            $sources[] = ['sourceId' => $identity->getPropertyId(), 'sourceType' => 'property'];
        }

        if ($result->from instanceof Coupon && $result->from->getHolderId() !== null) {
            $sources[] = ['sourceId' => $result->from->getHolderId(), 'sourceType' => 'collaborator'];
        }

        $code = $identity instanceof CouponIdentity ? ($identity->getCode() !== '' ? $identity->getCode() : $identity->getBindingCode()) : '';

        try {
            $this->notes->createNote(
                RegisterCouponNoteBlueprints::COUPON_SPLIT,
                'coupon',
                $result->into->getId(),
                $sources,
                ['splitCode' => $code, 'integration' => CouponLinkService::labelFor($identity->getIntegration())]
            );
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not write the note for a split coupon.', ['reason' => $e->getMessage()]);
        }
    }
}
