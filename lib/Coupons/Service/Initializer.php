<?php

namespace Siren\Coupons\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Coupons\Core\Datastores\Coupon\CouponDatastore;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore as CouponDatastoreInterface;
use Siren\Coupons\Core\Datastores\CouponIdentity\CouponIdentityDatastore;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore as CouponIdentityDatastoreInterface;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\CouponMergeSuggestionDatastore;
use Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces\CouponMergeSuggestionDatastore as CouponMergeSuggestionDatastoreInterface;
use Siren\Coupons\Core\Datastores\CouponUse\CouponUseDatastore;
use Siren\Coupons\Core\Datastores\CouponUse\Interfaces\CouponUseDatastore as CouponUseDatastoreInterface;
use Siren\Coupons\Service\Listeners\RegisterCouponCustomerData;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Coupons\Core\Interfaces\SaleCouponCodes;
use Siren\Coupons\Core\Interfaces\SaleOrderSummaries;
use Siren\Coupons\Service\Services\NoSaleCouponCodes;
use Siren\Coupons\Service\Services\NoSaleOrderSummaries;

/**
 * The Coupons contracts package's Service layer: the datastores, over
 * whichever handlers the build's storage package binds.
 *
 * Nothing reads or writes coupons through them yet. The imports, the
 * matcher and the store events that use them come in later changes. A
 * shopper's export and erasure reach the coupon codes they used.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    /**
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getListeners(): array
    {
        return [
            CustomerDataSourceRegistryInitiated::class => RegisterCouponCustomerData::class,
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            CouponDatastore::class => CouponDatastoreInterface::class,
            CouponIdentityDatastore::class => CouponIdentityDatastoreInterface::class,
            CouponUseDatastore::class => CouponUseDatastoreInterface::class,
            CouponMergeSuggestionDatastore::class => CouponMergeSuggestionDatastoreInterface::class,
            // No store to read earlier orders from, as on Siren Cloud. The
            // WordPress platform binds its own (see PlatformOverrides).
            NoSaleCouponCodes::class => SaleCouponCodes::class,
            NoSaleOrderSummaries::class => SaleOrderSummaries::class,
        ];
    }
}
