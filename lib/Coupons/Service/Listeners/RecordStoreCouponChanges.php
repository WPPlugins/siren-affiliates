<?php

namespace Siren\Coupons\Service\Listeners;

use DateTime;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponsImported;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Models\StoreCoupon;
use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Service\Services\StoreIdentityService;
use Throwable;

/**
 * The one write path for what stores report about their coupons: every
 * integration's coupon events become identities through the shared identity
 * service ({@see StoreIdentityService}), which creates, joins or adopts, and
 * ignores an event older than the last change it applied.
 *
 * The store is the current one: the install itself on WordPress, the
 * connected site or inbound source a request came from on Siren Cloud. A
 * failure is logged and never fails the store's own save.
 *
 * @implements CanHandle<CouponCreated|CouponUpdated|CouponDeleted|CouponsImported>
 */
class RecordStoreCouponChanges implements CanHandle
{
    public function __construct(
        protected StoreIdentityService $identities,
        protected CouponRecordKind $kind,
        protected CouponMatchContext $context,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        $propertyId = $event->propertyId ?? $this->context->propertyId();

        if ($propertyId === null) {
            $this->logger->warning('A store reported a coupon change, but Siren could not tell which store it came from.', ['event' => $event::getId()]);

            return;
        }

        if ($event instanceof CouponsImported) {
            foreach ($event->coupons as $coupon) {
                $this->record($this->fact($propertyId, $event->integration, $coupon, $coupon->deleted, $event->changedAt));
            }

            return;
        }

        if ($event instanceof CouponCreated || $event instanceof CouponUpdated) {
            $this->record($this->fact($propertyId, $event->integration, $event->coupon, $event->coupon->deleted, $event->changedAt));

            return;
        }

        $this->record($this->fact($propertyId, $event->integration, $event->coupon, true, $event->changedAt));
    }

    protected function fact(int $propertyId, string $integration, StoreCoupon $coupon, bool $deleted, DateTime $changedAt): StoreFact
    {
        return new StoreFact(
            $propertyId,
            strtolower(trim($integration)),
            $coupon->platformId,
            ['code' => $coupon->code, 'bindingCode' => $coupon->bindingCode],
            $deleted,
            $changedAt
        );
    }

    protected function record(StoreFact $fact): void
    {
        try {
            $this->identities->record($this->kind, $fact);
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not record a store coupon.', [
                'integration' => $fact->getIntegration(),
                'platformId' => $fact->getPlatformId(),
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
