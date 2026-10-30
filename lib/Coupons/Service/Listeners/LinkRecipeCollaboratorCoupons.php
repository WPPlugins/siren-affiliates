<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Coupons\Service\Services\CouponStores;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsRequested;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Throwable;

/**
 * Links a recipe collaborator's `coupons` list. Each code is linked at the
 * store and integration it names, or at every store and every integration
 * when it names neither. A WordPress site is one store, so a Property a
 * recipe from Siren Cloud names means that site. A code that can't be linked
 * is logged and the rest go on.
 *
 * @implements CanHandle<RecipeCollaboratorCouponsRequested>
 */
class LinkRecipeCollaboratorCoupons implements CanHandle
{
    public function __construct(
        protected CouponLinkService $links,
        protected CouponStores $stores,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipeCollaboratorCouponsRequested $event
     */
    public function handle(Event $event): void
    {
        $storeIds = null;

        foreach ($event->coupons as $coupon) {
            try {
                $propertyId = Fields::EVERY_PROPERTY;

                if ($coupon['propertyId'] !== null) {
                    $storeIds ??= array_column($this->stores->list(), 'id');

                    if (in_array($coupon['propertyId'], $storeIds, true)) {
                        $propertyId = $coupon['propertyId'];
                    } elseif ($storeIds !== [Fields::EVERY_PROPERTY]) {
                        $this->logger->warning('A recipe named a coupon code at a store this organization does not have, so it was left out.', ['code' => $coupon['code']]);
                        continue;
                    }
                }

                $this->links->linkAtStore($propertyId, $coupon['integration'] ?? Fields::EVERY_INTEGRATION, $coupon['code'], null, $event->collaborator->getId());
            } catch (Throwable $e) {
                $this->logger->warning('A recipe coupon code could not be linked.', ['code' => $coupon['code'], 'reason' => $e->getMessage()]);
            }
        }
    }
}
