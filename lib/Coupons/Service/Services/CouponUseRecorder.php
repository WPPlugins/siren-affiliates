<?php

namespace Siren\Coupons\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Interfaces\CouponMatchContext;
use Siren\Coupons\Core\Interfaces\OpenCouponUseClaim;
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
        protected CouponUseDatastore $uses,
        protected DateFormatterService $dates,
        protected OpenCouponUseClaim $claims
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
     * Records the use of a code on a sale Siren recorded before it kept
     * coupon uses, dated when the sale was made.
     *
     * A code counts when it matches a live coupon record, whether or not a
     * collaborator holds it, as a live sale's code does. A code with no
     * record is left alone and records nothing, so no coupon is made here. A
     * sale that already has a use of the coupon keeps it, so running it again
     * records nothing new. An open use of the code at the cart on the sale's
     * opportunity, made by the time of the sale, is linked to the sale, not
     * counted again. It writes the use and nothing else: no reward, no sale,
     * and no note.
     *
     * @param string|null $source The integration the sale came from, such as `wc`.
     * @return CouponUse|null The use recorded now, or null when nothing was.
     * @throws DatastoreErrorException
     */
    public function recordEarlierSale(string $code, ?string $source, ?int $opportunityId, int $transactionId, ?DateTime $soldAt = null): ?CouponUse
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $match = $this->matcher->match($code, $this->context->integration($source), $this->context->propertyId(), $this->context->inboundIntegrations());

        if ($match === null || $match->coupon->isStoreCredit()) {
            return null;
        }

        $uses = Rows::of($this->uses->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ]), CouponUse::class);

        foreach ($uses as $use) {
            if ($use->getCouponId() === $match->coupon->getId() || $use->getCouponIdentityId() === $match->identity->getId()) {
                return null;
            }
        }

        // A shopper who used the code at the cart while this sale was being
        // recorded left an open use on its opportunity. The sale takes that
        // use, as a live sale does, so the code is not counted twice. Only a
        // use made by the time of the sale counts: a returning customer's
        // newer cart belongs to their next sale. Another sale may take the
        // same use first, and then this one records its own.
        foreach ($this->openUsesBy($match->identity->getId(), $opportunityId, $soldAt) as $open) {
            if ($this->claims->claim($open->getId(), $transactionId)) {
                /** @var CouponUse $use */
                $use = $this->uses->find($open->getId());

                return $use;
            }
        }

        $attributes = [
            'couponId' => $match->coupon->getId(),
            'couponIdentityId' => $match->identity->getId(),
            'opportunityId' => $opportunityId,
            'transactionId' => $transactionId,
        ];

        if ($soldAt !== null) {
            $attributes['dateCreated'] = $this->dates->getDateStringOrNull($soldAt);
        }

        try {
            /** @var CouponUse $use */
            $use = $this->uses->create($attributes);

            return $use;
        } catch (DuplicateEntryException $e) {
            // Another run recorded it a moment before.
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
     * The open uses of a store identity on an opportunity made no later than
     * the sale, oldest first. None without an opportunity or a sale date.
     *
     * @return list<CouponUse>
     * @throws DatastoreErrorException
     */
    protected function openUsesBy(int $identityId, ?int $opportunityId, ?DateTime $soldAt): array
    {
        if ($opportunityId === null || $soldAt === null) {
            return [];
        }

        return Rows::of($this->uses->andWhere([
            ['column' => 'couponIdentityId', 'operator' => '=', 'value' => $identityId],
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'transactionId', 'operator' => 'IS NULL', 'value' => null],
            ['column' => 'dateCreated', 'operator' => '<=', 'value' => $this->dates->getDateStringOrNull($soldAt)],
        ], 5, null, 'id', 'ASC'), CouponUse::class);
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
