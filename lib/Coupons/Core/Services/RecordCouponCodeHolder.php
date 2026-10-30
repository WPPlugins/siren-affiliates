<?php

namespace Siren\Coupons\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * `coupon:CODE` from Siren's coupon records. Every live coupon the caller can
 * reach whose store copy spells the code, or names it as its binding code,
 * must credit the same collaborator. A code that credits two collaborators at
 * different stores, or that one store leaves unlinked, names nobody, so a
 * caller never credits the wrong person by naming only a code.
 */
class RecordCouponCodeHolder implements CouponCodeHolder
{
    /** How many store copies of one code are read. */
    protected const MAX_COPIES = 200;

    /** How many merges a coupon link is followed through. */
    protected const MERGE_HOPS = 10;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected ReachableProperties $reachable
    ) {
    }

    public function soleHolderOf(string $code): ?int
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        try {
            $reachable = $this->reachable->getReachablePropertyIds();
            $holders = [];

            foreach (['code', 'bindingCode'] as $column) {
                $clauses = [
                    ['column' => $column, 'operator' => '=', 'value' => $code],
                    ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
                ];

                foreach (Rows::of($this->identities->andWhere($clauses, self::MAX_COPIES), CouponIdentity::class) as $identity) {
                    if ($reachable !== null && !in_array($identity->getPropertyId(), $reachable, true) && $identity->getPropertyId() !== Fields::EVERY_PROPERTY) {
                        continue;
                    }

                    $coupon = $this->live($identity->getCouponId());

                    if ($coupon === null || $coupon->isStoreCredit()) {
                        continue;
                    }

                    $holders[$coupon->getHolderId() ?? 0] = true;
                }
            }
        } catch (DatastoreErrorException $e) {
            return null;
        }

        if (count($holders) !== 1) {
            return null;
        }

        $holderId = (int) array_key_first($holders);

        return $holderId > 0 ? $holderId : null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function live(int $couponId): ?Coupon
    {
        for ($hop = 0; $hop < self::MERGE_HOPS; $hop++) {
            try {
                $coupon = $this->coupons->find($couponId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$coupon instanceof Coupon) {
                return null;
            }

            if ($coupon->getMergedIntoId() === null) {
                return $coupon;
            }

            $couponId = $coupon->getMergedIntoId();
        }

        return null;
    }
}
