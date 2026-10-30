<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Coupons\Core\Support\CreditCouponType;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Store credit codes kept as Siren coupons, told apart from affiliate codes
 * by their currency. Each is one coupon for one collaborator and currency,
 * with one identity, at the store it was made at, for every integration.
 *
 * Until the credit features stop writing `credit_coupon_{CURRENCY}`
 * aliases, the alias mirror keeps these in step, so the credit features can
 * read either.
 */
class CreditCouponRecords
{
    /** How many credit codes one currency's cleanup reads at a time. */
    protected const PAGE = 500;

    public function __construct(
        protected CouponDatastore $coupons,
        protected CouponIdentityDatastore $identities
    ) {
    }

    /**
     * Records a credit code, or relinks the one at that store to its holder.
     *
     * @throws DatastoreErrorException
     */
    public function hold(CreditCouponType $credit, string $code, int $holderId): Coupon
    {
        $code = trim($code);
        $existing = $this->couponAt($credit, $code);

        if ($existing !== null) {
            if ($existing->getHolderId() !== $holderId) {
                $this->coupons->update($existing->getId(), ['holderId' => $holderId]);
            }

            return $existing;
        }

        /** @var Coupon $coupon */
        $coupon = $this->coupons->create(['code' => $code, 'holderId' => $holderId, 'currency' => $credit->currency]);
        $this->identities->create([
            'couponId' => $coupon->getId(),
            Fields::PROPERTY_ID => $credit->propertyId,
            Fields::INTEGRATION => Fields::EVERY_INTEGRATION,
            'code' => $code,
        ]);

        return $coupon;
    }

    /**
     * Removes a credit code. Siren made it, so nothing of it stays.
     *
     * @throws DatastoreErrorException
     */
    public function free(CreditCouponType $credit, string $code): void
    {
        $coupon = $this->couponAt($credit, trim($code));

        if ($coupon !== null) {
            $this->remove($coupon);
        }
    }

    /**
     * Removes every credit code of a currency, as deleting the currency does.
     *
     * @throws DatastoreErrorException
     */
    public function forgetCurrency(string $currency): int
    {
        $removed = 0;

        do {
            $page = Rows::of($this->coupons->andWhere([['column' => 'currency', 'operator' => '=', 'value' => $currency]], self::PAGE), Coupon::class);

            foreach ($page as $coupon) {
                $this->remove($coupon);
                $removed++;
            }
        } while (count($page) === self::PAGE);

        return $removed;
    }

    /**
     * The credit code a collaborator holds in a currency, or null.
     *
     * @throws DatastoreErrorException
     */
    public function codeFor(int $collaboratorId, string $currency): ?string
    {
        $found = Rows::of($this->coupons->andWhere([
            ['column' => 'holderId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
        ], 1, null, 'id', 'ASC'), Coupon::class);

        return isset($found[0]) ? $found[0]->getCode() : null;
    }

    /**
     * Who a credit code in a currency belongs to, or null.
     *
     * @throws DatastoreErrorException
     */
    public function holderOf(string $code, string $currency): ?int
    {
        foreach (Rows::of($this->identities->andWhere([
            ['column' => 'code', 'operator' => '=', 'value' => trim($code)],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ], 20), CouponIdentity::class) as $identity) {
            $coupon = $this->find($identity->getCouponId());

            if ($coupon !== null && $coupon->getCurrency() === $currency) {
                return $coupon->getHolderId();
            }
        }

        return null;
    }

    /**
     * The credit coupon at this store in this currency with this code.
     *
     * @throws DatastoreErrorException
     */
    public function couponAt(CreditCouponType $credit, string $code): ?Coupon
    {
        foreach (Rows::of($this->identities->andWhere([
            ['column' => 'code', 'operator' => '=', 'value' => $code],
            ['column' => Fields::PROPERTY_ID, 'operator' => '=', 'value' => $credit->propertyId],
            ['column' => Fields::INTEGRATION, 'operator' => '=', 'value' => Fields::EVERY_INTEGRATION],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ], 20), CouponIdentity::class) as $identity) {
            $coupon = $this->find($identity->getCouponId());

            if ($coupon !== null && $coupon->getCurrency() === $credit->currency) {
                return $coupon;
            }
        }

        return null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function find(int $couponId): ?Coupon
    {
        try {
            $coupon = $this->coupons->find($couponId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $coupon instanceof Coupon ? $coupon : null;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function remove(Coupon $coupon): void
    {
        /** @phpstan-ignore argument.type */
        $this->identities->deleteWhere([['column' => 'couponId', 'operator' => '=', 'value' => $coupon->getId()]]);
        $this->coupons->delete($coupon->getId());
    }
}
