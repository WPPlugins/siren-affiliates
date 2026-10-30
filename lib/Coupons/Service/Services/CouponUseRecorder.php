<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Models\CouponMatch;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\Coupons\Core\Services\CouponMatcher;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * Records coupon uses against Siren's coupon records: the coupon, the store
 * identity the store named, the shopper's opportunity, and the sale once
 * Siren records it.
 *
 * The code is matched once, here at the edge, and everything after works on
 * Siren's ids. A code Siren hasn't recorded yet, such as a Shopify code or
 * one made before the store connected, becomes a coupon with no collaborator
 * and an identity at the store with no store id, which the store's own event
 * later adopts. Store credit codes are never recorded as uses.
 */
class CouponUseRecorder
{
    public function __construct(
        protected CouponMatcher $matcher,
        protected CouponMatchContext $context,
        protected StoreIdentityService $identities,
        protected CouponRecordKind $kind,
        protected CouponUseDatastore $uses
    ) {
    }

    /**
     * Records a use of a code on an opportunity, once for each opportunity
     * and store identity until a sale takes it. Returns the use, or null when
     * the code is a store credit code or the store can't be told.
     *
     * @param string|null $source The integration the use named.
     * @throws DatastoreErrorException
     */
    public function recordUse(string $code, ?string $source, ?int $opportunityId): ?CouponUse
    {
        $match = $this->matchOrRecord($code, $source);

        if ($match === null) {
            return null;
        }

        if ($opportunityId !== null) {
            $open = $this->openUses($match->identity->getId(), $opportunityId);

            if ($open !== []) {
                return $open[0];
            }
        }

        /** @var CouponUse $use */
        $use = $this->uses->create([
            'couponId' => $match->coupon->getId(),
            'couponIdentityId' => $match->identity->getId(),
            'opportunityId' => $opportunityId,
        ]);

        return $use;
    }

    /**
     * Links a sale's code to its use: the use the shopper made at the cart on
     * the same opportunity, or a new one when the code wasn't used at the
     * cart, such as on a sale recorded straight from an order.
     *
     * @throws DatastoreErrorException
     */
    public function recordSale(string $code, ?string $source, ?int $opportunityId, int $transactionId): ?CouponUse
    {
        $match = $this->matchOrRecord($code, $source);

        if ($match === null) {
            return null;
        }

        $existing = Rows::of($this->uses->andWhere([
            ['column' => 'couponIdentityId', 'operator' => '=', 'value' => $match->identity->getId()],
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ], 1), CouponUse::class);

        if ($existing !== []) {
            return $existing[0];
        }

        $open = $opportunityId === null ? [] : $this->openUses($match->identity->getId(), $opportunityId);

        try {
            if ($open !== []) {
                $this->uses->update($open[0]->getId(), ['transactionId' => $transactionId]);
                /** @var CouponUse $use */
                $use = $this->uses->find($open[0]->getId());

                return $use;
            }

            /** @var CouponUse $use */
            $use = $this->uses->create([
                'couponId' => $match->coupon->getId(),
                'couponIdentityId' => $match->identity->getId(),
                'opportunityId' => $opportunityId,
                'transactionId' => $transactionId,
            ]);

            return $use;
        } catch (DuplicateEntryException $e) {
            // Another delivery of the same sale linked it a moment before.
            return null;
        }
    }

    /**
     * The coupon a code names at the current store, recording it when Siren
     * doesn't know it yet. Null for a store credit code, or when the store
     * can't be told.
     *
     * @throws DatastoreErrorException
     */
    protected function matchOrRecord(string $code, ?string $source): ?CouponMatch
    {
        $code = trim($code);
        $integration = $this->context->integration($source);
        $propertyId = $this->context->propertyId();

        if ($code === '') {
            return null;
        }

        $match = $this->matcher->match($code, $integration, $propertyId, $this->context->inboundIntegrations());

        if ($match !== null) {
            return $match->coupon->isStoreCredit() ? null : $match;
        }

        if ($integration === null || $propertyId === null || $this->matcher->isStoreCreditCode($code, $integration, $propertyId)) {
            return null;
        }

        $identity = $this->identities->record($this->kind, new StoreFact($propertyId, $integration, null, ['code' => $code], null))->identity;

        if (!$identity instanceof CouponIdentity) {
            return null;
        }

        $coupon = $this->kind->getRecords()->find($identity->getCouponId());

        return $coupon instanceof Coupon && !$coupon->isStoreCredit() ? new CouponMatch($coupon, $identity) : null;
    }

    /**
     * The uses of a store identity on an opportunity that no sale took yet.
     *
     * @return list<CouponUse>
     * @throws DatastoreErrorException
     */
    protected function openUses(int $identityId, int $opportunityId): array
    {
        return Rows::of($this->uses->andWhere([
            ['column' => 'couponIdentityId', 'operator' => '=', 'value' => $identityId],
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'transactionId', 'operator' => 'IS NULL', 'value' => null],
        ], 1, null, 'id', 'ASC'), CouponUse::class);
    }
}
