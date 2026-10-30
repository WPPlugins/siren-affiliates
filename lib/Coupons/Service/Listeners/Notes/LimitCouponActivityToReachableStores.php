<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * A member limited to some Properties reads a coupon's feed only when the
 * coupon works at one of them. A coupon whose stores are all "every store",
 * or that has none, is read only with org-wide access. Within a feed, notes
 * about other Properties stay hidden, because each note links its Property.
 *
 * @implements CanHandle<NoteSourceReadScopeRegistryInitiated>
 */
class LimitCouponActivityToReachableStores implements CanHandle
{
    public function __construct(
        protected ReachableProperties $reachable,
        protected CouponIdentityDatastore $identities
    ) {
    }

    /**
     * @param NoteSourceReadScopeRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addScope('coupon', function (): ?array {
            $reachable = $this->reachable->getReachablePropertyIds();

            if ($reachable === null) {
                return null;
            }

            if ($reachable === []) {
                return [];
            }

            $ids = [];
            foreach (Rows::of($this->identities->andWhere([['column' => Fields::PROPERTY_ID, 'operator' => 'IN', 'value' => $reachable]], 10000), CouponIdentity::class) as $identity) {
                $ids[$identity->getCouponId()] = true;
            }

            return array_keys($ids);
        });
    }
}
