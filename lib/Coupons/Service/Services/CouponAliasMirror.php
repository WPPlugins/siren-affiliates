<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Kinds\CouponRecordKind;
use Siren\Coupons\Core\Support\CouponAliasScope;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Keeps Siren's coupon records in step with the coupon aliases, while both
 * exist: each alias row is a Siren coupon with one identity at the alias's
 * exact scope ({@see CouponAliasScope}), holding the alias's code and
 * linked to its collaborator.
 *
 * - **Holding a code** finds the live identity at that exact scope with the
 *   code, or creates the coupon and identity, and links the collaborator.
 *   It never joins a wide identity or another store's coupon, because an
 *   alias only ever spoke for its own scope. When that coupon also works at
 *   stores the caller can't reach, the identity is split off first, so an
 *   older caller's alias still changes only its own store.
 * - **Moving a code** to a new alias type moves its identity to the new
 *   scope in place, so the coupon keeps its uses and holder.
 * - **Freeing a code** unlinks the coupon at that scope, when it still
 *   credits the collaborator the alias named.
 * - **Importing** creates the coupon for an alias that has none, and leaves
 *   an existing one alone, so running it again changes nothing.
 *
 * Store credit coupons are never linked or unlinked here: their codes are
 * kept by the store credit features.
 */
class CouponAliasMirror
{
    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities,
        protected ReachableProperties $reachable,
        protected StoreRecordMergeService $merges,
        protected CouponRecordKind $kind
    ) {
    }

    /**
     * Links the coupon a store's code names to a collaborator, creating the
     * coupon and its identity when Siren has none at that scope.
     *
     * @throws DatastoreErrorException
     */
    public function hold(string $aliasType, string $code, int $holderId): ?Coupon
    {
        $scope = CouponAliasScope::of($aliasType);
        $code = trim($code);

        if ($scope === null || $code === '') {
            return null;
        }

        $identity = $this->identityAt($scope, $code);
        $coupon = $identity === null ? null : $this->live($identity->getCouponId());

        if ($identity === null || $coupon === null) {
            return $this->create($scope, $code, $holderId);
        }

        if (!$coupon->isStoreCredit() && $coupon->getHolderId() !== $holderId) {
            if (!$this->reachesEveryStoreOf($coupon->getId())) {
                /** @var Coupon $coupon */
                $coupon = $this->merges->split($this->kind, $identity->getId())->into;
            }

            $this->coupons->update($coupon->getId(), ['holderId' => $holderId]);
        }

        return $coupon;
    }

    /**
     * Moves the coupon of an alias whose type changed to the new type's scope,
     * by moving its identity in place, so the coupon keeps its uses and holder
     * and no second coupon is made. When the old scope has no identity with
     * the code, or the new scope already has one, the code is held at the new
     * scope instead.
     *
     * @throws DatastoreErrorException
     */
    public function move(string $fromType, string $toType, string $code, int $holderId): ?Coupon
    {
        $from = CouponAliasScope::of($fromType);
        $to = CouponAliasScope::of($toType);
        $code = trim($code);

        if ($from === null || $to === null || $code === '') {
            return null;
        }

        $identity = $this->identityAt($from, $code);

        if ($identity !== null && $this->identityAt($to, $code) === null) {
            try {
                $this->identities->update($identity->getId(), [
                    Fields::PROPERTY_ID => $to->propertyId,
                    Fields::INTEGRATION => $to->integration,
                ]);
            } catch (DuplicateEntryException $e) {
                // Another writer took the code at the new scope first. The
                // hold below links that coupon.
            }
        }

        return $this->hold($toType, $code, $holderId);
    }

    /**
     * Whether the caller reaches every store the coupon works at.
     *
     * @throws DatastoreErrorException
     */
    protected function reachesEveryStoreOf(int $couponId): bool
    {
        $reachable = $this->reachable->getReachablePropertyIds();

        if ($reachable === null) {
            return true;
        }

        foreach (Rows::of($this->identities->andWhere([
            ['column' => 'couponId', 'operator' => '=', 'value' => $couponId],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ]), CouponIdentity::class) as $identity) {
            if (!in_array($identity->getPropertyId(), $reachable, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Unlinks the coupon a store's code names, when it still credits the
     * collaborator the alias named. Null unlinks whoever holds it.
     *
     * @throws DatastoreErrorException
     */
    public function free(string $aliasType, string $code, ?int $formerHolderId = null): void
    {
        $scope = CouponAliasScope::of($aliasType);
        $code = trim($code);

        if ($scope === null || $code === '') {
            return;
        }

        $coupon = $this->couponAt($scope, $code);

        if ($coupon === null || $coupon->isStoreCredit() || $coupon->getHolderId() === null) {
            return;
        }

        if ($formerHolderId === null || $coupon->getHolderId() === $formerHolderId) {
            $this->coupons->update($coupon->getId(), ['holderId' => null]);
        }
    }

    /**
     * Brings one alias over: creates its coupon and identity when the alias
     * has none yet. Returns true when it created them.
     *
     * @throws DatastoreErrorException
     */
    public function import(string $aliasType, string $code, int $holderId): bool
    {
        $scope = CouponAliasScope::of($aliasType);
        $code = trim($code);

        if ($scope === null || $code === '' || $this->couponAt($scope, $code) !== null) {
            return false;
        }

        $this->create($scope, $code, $holderId);

        return true;
    }

    /**
     * Whether an alias has its coupon: a live identity at the alias's scope
     * with its code, on a coupon linked to the alias's collaborator.
     *
     * @throws DatastoreErrorException
     */
    public function mirrors(string $aliasType, string $code, int $holderId): bool
    {
        $scope = CouponAliasScope::of($aliasType);

        if ($scope === null) {
            return false;
        }

        return $this->couponAt($scope, trim($code))?->getHolderId() === $holderId;
    }

    /**
     * The live coupon whose identity at this exact scope holds the code,
     * followed through any merge.
     *
     * @throws DatastoreErrorException
     */
    public function couponAt(CouponAliasScope $scope, string $code): ?Coupon
    {
        $identity = $this->identityAt($scope, $code);

        return $identity === null ? null : $this->live($identity->getCouponId());
    }

    /**
     * The live identity at this exact scope that holds the code.
     *
     * @throws DatastoreErrorException
     */
    protected function identityAt(CouponAliasScope $scope, string $code): ?CouponIdentity
    {
        $found = Rows::of($this->identities->where([
            ['type' => 'AND', 'clauses' => [
                ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $scope->propertyId],
                ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => $scope->integration],
                ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'code', 'operator' => '=', 'value' => $code],
                ['column' => 'bindingCode', 'operator' => '=', 'value' => $code],
            ]],
        ], 1), CouponIdentity::class);

        return $found[0] ?? null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function create(CouponAliasScope $scope, string $code, int $holderId): Coupon
    {
        /** @var Coupon $coupon */
        $coupon = $this->coupons->create(['code' => $code, 'holderId' => $holderId]);

        $this->identities->create([
            'couponId' => $coupon->getId(),
            Fields::PROPERTY_ID => $scope->propertyId,
            Fields::INTEGRATION => $scope->integration,
            'code' => $code,
        ]);

        return $coupon;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function live(int $couponId): ?Coupon
    {
        for ($hop = 0; $hop < 10; $hop++) {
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
