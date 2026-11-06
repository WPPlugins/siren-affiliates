<?php

namespace Siren\Coupons\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordUpdated;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Events\CouponsMerged;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Service\Services\EarlierCouponUseQueue;

/**
 * Reads the store's earlier sales again when a coupon gets a holder, so the
 * sales that used its code before it was assigned get their uses.
 *
 * A coupon gets a holder when it is made for a collaborator, when a
 * collaborator is assigned to it, or when coupons are merged into one that
 * has one. A store credit coupon never counts uses, so it asks for nothing,
 * and neither does a merge whose surviving coupon has no holder. A new coupon
 * with no holder asks for nothing either: a store saves one for every coupon
 * it makes, and a new code has no earlier orders. The store's coupons that
 * did exist before Siren read them ask once, when that read ends
 * ({@see \Siren\Coupons\Service\Executors\CouponRebuildJobExecutor}). Requests
 * coalesce into one more pass ({@see EarlierCouponUseQueue::restart()}),
 * also during the first import. The import only adds uses a sale doesn't
 * have yet. Where no store can be read, as on Siren Cloud,
 * nothing is queued. A failure is logged and never undoes the change that
 * caused it.
 *
 * @implements CanHandle<RecordCreated|RecordUpdated|CouponsMerged>
 */
class RestartEarlierSaleCouponUses implements CanHandle
{
    public function __construct(
        protected EarlierCouponUseQueue $queue,
        protected CouponDatastore $coupons,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        try {
            if ($this->gainsHolder($event)) {
                $this->queue->restart();
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Siren could not queue the earlier coupon uses of a newly held code.', ['error' => get_class($e)]);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function gainsHolder(Event $event): bool
    {
        if ($event instanceof RecordCreated) {
            $record = $event->getRecord();

            return $record instanceof Coupon && self::isHeldAttributionCoupon($record);
        }

        if ($event instanceof RecordUpdated) {
            $data = $event->getData();

            if ($event->getType() !== Coupon::class || ($data['holderId'] ?? null) === null) {
                return false;
            }

            $id = $event->getIdentity()['id'] ?? null;

            return is_numeric($id) && $this->isHeld((int) $id);
        }

        return $event instanceof CouponsMerged && $this->isHeld($event->getSurvivorId());
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function isHeld(int $couponId): bool
    {
        try {
            $coupon = $this->coupons->find($couponId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        return $coupon instanceof Coupon && self::isHeldAttributionCoupon($coupon);
    }

    /** A collaborator's coupon, not a store credit coupon, which never counts uses. */
    protected static function isHeldAttributionCoupon(Coupon $coupon): bool
    {
        return $coupon->getHolderId() !== null && !$coupon->isStoreCredit();
    }
}
