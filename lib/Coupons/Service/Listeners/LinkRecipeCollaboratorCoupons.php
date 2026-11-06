<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Service\Services\CouponCodeHolders;
use Siren\Coupons\Service\Services\CouponLinkService;
use Siren\Coupons\Service\Services\CouponStores;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsRequested;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Throwable;

/**
 * Links a recipe collaborator's `coupons` list. Each code is linked at the
 * store and integration it names, or at every store and every integration
 * when it names neither. A WordPress site is one store, so a Property a
 * recipe from Siren Cloud names means that site.
 *
 * A code Siren doesn't have yet is recorded and waits for the store to send
 * it, and credits the collaborator from then on. A code another
 * collaborator holds is never moved to this one. It is left as it is and
 * the import's result says so. A code that can't be linked for any other
 * reason is noted the same way, and the rest go on.
 *
 * @implements CanHandle<RecipeCollaboratorCouponsRequested>
 */
class LinkRecipeCollaboratorCoupons implements CanHandle
{
    public function __construct(
        protected CouponLinkService $links,
        protected CouponStores $stores,
        protected LoggerStrategy $logger,
        protected CouponCodeHolders $holders
    ) {
    }

    /**
     * @param RecipeCollaboratorCouponsRequested $event
     */
    public function handle(Event $event): void
    {
        $storeIds = null;
        $collaboratorId = $event->collaborator->getId();

        try {
            $known = $this->holders->lookup(array_column($event->coupons, 'code'));
        } catch (Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \RuntimeException($e->getMessage(), 0, $e));
            $event->refuse('Siren could not check their coupon codes, so none were linked.');

            return;
        }

        foreach ($event->coupons as $coupon) {
            $holderId = $known[strtolower($coupon['code'])]['holderId'] ?? null;

            if ($holderId !== null && $holderId !== $collaboratorId) {
                $event->refuse('The coupon code ' . $coupon['code'] . ' already credits another collaborator, so it was left as it is.');
                continue;
            }

            try {
                $propertyId = Fields::EVERY_PROPERTY;

                if ($coupon['propertyId'] !== null) {
                    $storeIds ??= array_column($this->stores->list(), 'id');

                    if (in_array($coupon['propertyId'], $storeIds, true)) {
                        $propertyId = $coupon['propertyId'];
                    } elseif ($storeIds !== [Fields::EVERY_PROPERTY]) {
                        $this->logger->warning('A recipe named a coupon code at a store this organization does not have, so it was left out.', ['code' => $coupon['code']]);
                        $event->refuse('The coupon code ' . $coupon['code'] . ' names a store this organization does not have, so it was left out.');
                        continue;
                    }
                }

                $this->links->linkAtStore($propertyId, $coupon['integration'] ?? Fields::EVERY_INTEGRATION, $coupon['code'], null, $collaboratorId);
            } catch (Throwable $e) {
                $this->logger->warning('A recipe coupon code could not be linked.', ['code' => $coupon['code'], 'reason' => $e->getMessage()]);
                $event->refuse('The coupon code ' . $coupon['code'] . ' could not be linked: ' . $e->getMessage());
            }
        }
    }
}
