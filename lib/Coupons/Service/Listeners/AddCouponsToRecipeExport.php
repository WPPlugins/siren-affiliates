<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Recipes\Core\Events\RecipeCollaboratorCouponsExportRequested;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Exports each collaborator's coupon codes as a recipe's `coupons` list: one
 * entry for each store copy of a linked coupon, with that store's spelling,
 * its integration and its store. Store credit, and codes removed from their
 * store, stay out.
 *
 * @implements CanHandle<RecipeCollaboratorCouponsExportRequested>
 */
class AddCouponsToRecipeExport implements CanHandle
{
    /** How many linked coupons one export reads. */
    protected const MAX = 10000;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipeCollaboratorCouponsExportRequested $event
     */
    public function handle(Event $event): void
    {
        $out = $event->getCoupons();

        try {
            $coupons = Rows::of($this->coupons->andWhere([
                ['column' => 'holderId', 'operator' => 'IS NOT NULL', 'value' => null],
                ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
                ['column' => 'currency', 'operator' => 'IS NULL', 'value' => null],
            ], self::MAX, null, 'id', 'ASC'), Coupon::class);

            foreach ($coupons as $coupon) {
                $holderId = $coupon->getHolderId();

                if ($holderId === null) {
                    continue;
                }

                foreach (Rows::of($this->identities->andWhere([
                    ['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()],
                    ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
                ], null, null, Fields::ID, 'ASC'), CouponIdentity::class) as $identity) {
                    $code = $identity->getCode() !== '' ? $identity->getCode() : $identity->getBindingCode();

                    if ($code !== '') {
                        $out->add($holderId, $code, $identity->getIntegration(), $identity->getPropertyId());
                    }
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return;
        }

        // Only once every code is in, so a failed read keeps the older aliases.
        $out->markAnswered();
    }
}
