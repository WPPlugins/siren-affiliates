<?php

namespace Siren\Coupons\Service\CustomerData;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponUse;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;

/**
 * The coupon codes a shopper used, from the `couponUses` table.
 *
 * A coupon use is a ledger record: this coupon was used on this sale. Erasure
 * keeps it, as the sale itself is kept, and clears the shopper's opportunity
 * from it, so the use no longer leads to the shopper.
 */
class CouponUsesCustomerDataSource implements CustomerDataSource
{
    public function __construct(
        protected CouponUseDatastore $uses,
        protected CouponDatastore $coupons
    ) {
    }

    public static function getId(): string
    {
        return 'coupon-uses';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $uses = $this->usesOf($subject);
        $codes = $this->codesOf($uses);
        $items = [];

        foreach ($uses as $use) {
            $items[] = new CustomerDataItem(
                'siren-customer-coupons',
                'Referral program: coupon codes used',
                'coupon-use-' . $use->getId(),
                [
                    'Coupon code' => $codes[$use->getCouponId()] ?? '',
                    'Date' => $use->getCreatedDate()->format('Y-m-d H:i:s'),
                    'Sale record' => $use->getTransactionId() === null ? '' : (string) $use->getTransactionId(),
                ]
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $cleared = 0;

        try {
            foreach ($this->usesOf($subject) as $use) {
                $this->uses->update($use->getId(), ['opportunityId' => null]);
                $cleared++;
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not clear this customer from the coupon codes they used. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($cleared);
    }

    /**
     * @return list<CouponUse>
     * @throws DatastoreErrorException
     */
    protected function usesOf(CustomerDataSubject $subject): array
    {
        $uses = [];

        foreach (array_chunk($subject->getOpportunityIds(), 100) as $chunk) {
            /** @var list<CouponUse> $found */
            $found = $this->uses->andWhere([
                ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            $uses = array_merge($uses, $found);
        }

        return $uses;
    }

    /**
     * @param list<CouponUse> $uses
     * @return array<int, string> Coupon id => code.
     * @throws DatastoreErrorException
     */
    protected function codesOf(array $uses): array
    {
        $ids = array_values(array_unique(array_map(static fn(CouponUse $use): int => $use->getCouponId(), $uses)));
        $codes = [];

        foreach (array_chunk($ids, 100) as $chunk) {
            /** @var list<Coupon> $coupons */
            $coupons = $this->coupons->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($coupons as $coupon) {
                $codes[$coupon->getId()] = $coupon->getCode();
            }
        }

        return $codes;
    }
}
