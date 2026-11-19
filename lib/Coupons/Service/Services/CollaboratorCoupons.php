<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreNames;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * The coupon codes linked to one collaborator that a shopper can use, each
 * with the stores it works at and that store's own spelling of it. The one
 * copy of this rule: the collaborator's `coupons` field
 * ({@see \Siren\Coupons\Service\Listeners\RegisterCollaboratorCouponsField})
 * and the portal's codes ({@see \Siren\SaaS\Collaborators\Portal\OrgCouponCodes})
 * both read it.
 *
 * A coupon the collaborator holds, not merged into another, and not a store
 * credit code (`currency` is null). Each live store copy (identity) is
 * listed with its own `code`, which can differ from the coupon's after a
 * merge. A store copy with no code a shopper can type, such as a Stripe
 * promotion known only by its binding id, is left out, and a coupon left
 * with no store is left out.
 *
 * Reads run in the caller's tenant scope.
 */
class CollaboratorCoupons
{
    /** The most coupons listed for one collaborator. */
    public const MAX = 200;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected StoreNames $names
    ) {
    }

    /**
     * Ordered by the coupon's code. `storeName` is null where the store has no
     * name to show, such as property 0 (every store) or the one store of a
     * WordPress site.
     *
     * @return list<array{id: int, code: string, stores: list<array{propertyId: int, storeName: string|null, integration: string, integrationLabel: string, code: string}>}>
     * @throws DatastoreErrorException
     */
    public function of(int $collaboratorId): array
    {
        $coupons = Rows::of($this->coupons->andWhere([
            ['column' => 'holderId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null],
            ['column' => 'currency', 'operator' => 'IS NULL', 'value' => null],
        ], self::MAX, null, 'code', 'ASC'), Coupon::class);

        $listed = [];
        foreach ($coupons as $coupon) {
            $stores = [];

            foreach (Rows::of($this->identities->andWhere([
                ['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()],
                ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ], null, null, Fields::ID, 'ASC'), CouponIdentity::class) as $identity) {
                if ($identity->getCode() === '') {
                    continue;
                }

                $stores[] = [
                    'propertyId' => $identity->getPropertyId(),
                    'storeName' => $this->names->nameOf($identity->getPropertyId()),
                    'integration' => $identity->getIntegration(),
                    'integrationLabel' => CouponLinkService::labelFor($identity->getIntegration()),
                    'code' => $identity->getCode(),
                ];
            }

            if ($stores !== []) {
                $listed[] = ['id' => $coupon->getId(), 'code' => $coupon->getCode(), 'stores' => $stores];
            }
        }

        return $listed;
    }
}
