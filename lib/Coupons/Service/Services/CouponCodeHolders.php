<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * What Siren knows about coupon codes before an import links them: whether
 * a store has sent the code, and who it credits now.
 *
 * A code a store sent carries the store's own id for it. A code that was
 * only typed in, on the Coupon codes screen or by an import, waits for the
 * store to send it, and credits its collaborator once the store does and a
 * shopper uses it. Codes ignore case, as every coupon lookup does.
 */
class CouponCodeHolders
{
    /** No store has sent the code yet. */
    public const WAITING = 'waiting';

    /** A store sent the code. */
    public const STORE = 'store';

    public function __construct(
        protected CouponIdentityDatastore $identities,
        protected CouponDatastore $coupons
    ) {
    }

    /**
     * Each code Siren has, by its lower-case form: whether a store sent it,
     * and the collaborator it credits, if any. A code Siren doesn't have is
     * left out.
     *
     * @param list<string> $codes
     * @return array<string, array{state: string, holderId: int|null}>
     * @throws DatastoreErrorException
     */
    public function lookup(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $codes), static fn (string $code) => $code !== '')));
        $found = [];

        foreach (array_chunk($codes, 500) as $chunk) {
            /** @var list<CouponIdentity> $identities */
            $identities = $this->identities->andWhere([
                ['column' => 'code', 'operator' => 'IN', 'value' => $chunk],
                ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ]);

            foreach ($identities as $identity) {
                $key = strtolower($identity->getCode());
                $coupon = $this->liveCoupon($identity->getCouponId());

                if ($coupon === null || $coupon->isStoreCredit()) {
                    continue;
                }

                $state = $identity->getPlatformId() !== null ? self::STORE : self::WAITING;
                $before = $found[$key] ?? null;

                $found[$key] = [
                    'state' => $before !== null && $before['state'] === self::STORE ? self::STORE : $state,
                    'holderId' => $before['holderId'] ?? $coupon->getHolderId(),
                ];
            }
        }

        return $found;
    }

    /**
     * The coupon a merge left standing, or null when it is gone.
     *
     * @throws DatastoreErrorException
     */
    protected function liveCoupon(int $couponId): ?Coupon
    {
        for ($hops = 0; $hops < 5; $hops++) {
            try {
                $coupon = $this->coupons->find($couponId);
            } catch (RecordNotFoundException $e) {
                return null;
            }

            if (!$coupon instanceof Coupon) {
                return null;
            }

            if (!$coupon->isMerged()) {
                return $coupon;
            }

            $couponId = (int) $coupon->getMergedIntoId();
        }

        return null;
    }
}
