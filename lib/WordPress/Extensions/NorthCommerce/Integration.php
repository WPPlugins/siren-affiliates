<?php

namespace Siren\WordPress\Extensions\NorthCommerce;

use Siren\Core\Interfaces\VersionProvider;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Commerce\Events\CouponApplied;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Traits\ShowsStoreFeatures;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\WordPress\Extensions\NorthCommerce\Transformers\CouponAppliedTransformer;
use Siren\WordPress\Extensions\NorthCommerce\Transformers\RefundTriggeredTransformer;
use Siren\WordPress\Extensions\NorthCommerce\Transformers\RenewalTriggeredTransformer;
use Siren\WordPress\Extensions\NorthCommerce\Transformers\SaleTriggeredTransformer;
use Siren\WordPress\Extensions\NorthCommerce\Transformers\TransactionCompletedTransformer;
use Siren\WordPress\Extensions\NorthCommerce\Services\CouponAdminService;
use Siren\WordPress\Extensions\NorthCommerce\Services\ProductAdminService;

class Integration implements Extension, HasEventBindings, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources
{
    use HasSettableContainer;
    use ShowsStoreFeatures;

    protected bool $isActive = false;

    public function getName() : string
    {
        return 'North Commerce';
    }

    public function getDescription() : string
    {
        return 'Makes it possible to award engagements for actions within North Commerce';
    }

    public function canActivate() : bool
    {
        return class_exists('North_Commerce');
    }

    public function getSupports() : array
    {
        return [
          Features::Coupons,
          Features::Renewals,
        ];
    }

    public function getEventBindings() : array
    {
        $saleTransformerCallback = fn($event, $table, $old, $new, $processed) => $this->container->get(
          SaleTriggeredTransformer::class
        )->getSaleTriggeredEvent($event, $table, $old, $new, $processed);

        $transactionCompletedTransformer = fn($event, $table, $old, $new, $processed) => $this->container->get(
          TransactionCompletedTransformer::class
        )->getTransactionCompletedEvent($event, $table, $old, $new, $processed);

        $renewalTransformerCallback = fn($event, $table, $old, $new, $processed) => $this->container->get(
          RenewalTriggeredTransformer::class
        )->getRenewalTriggeredEvent($event, $table, $old, $new, $processed);

        $couponTransformerCallback = fn($event, $table, $old, $new, $processed) => $this->container->get(
          CouponAppliedTransformer::class
        )->getCouponAppliedEvent($event, $table, $old, $new, $processed);

        $refundTransformerCallback = fn($event, $table, $old, $new, $processed) => $this->container->get(
          RefundTriggeredTransformer::class
        )->getRefundTriggeredEvent($event, $table, $old, $new, $processed);

        return [
          SaleTriggered::class => [
            ['action' => 'nc_db_event/order.purchase', 'transformer' => $saleTransformerCallback],
          ],

          CouponApplied::class => [
            ['action' => 'nc_db_event/coupon.coupon_redeemed', 'transformer' => $couponTransformerCallback],
          ],

          TransactionCompleted::class => [
            ['action' => 'nc_db_event/database.updated', 'transformer' => $transactionCompletedTransformer],
          ],

          RefundTriggered::class  => [
            ['action' => 'nc_db_event/order.payment_refunded', 'transformer' => $refundTransformerCallback],
            ['action' => 'nc_db_event/order.payment_partially_refunded', 'transformer' => $refundTransformerCallback],
          ],

          /**
           * North Commerce charges each subscription or payment plan cycle as
           * a new order, and fires order.purchase when it is paid, as it does
           * for a first purchase. The sale transformer passes over renewal
           * orders, and this one raises their renewals. Its database.updated
           * event, which approves the order's transaction, comes after.
           */
          RenewalTriggered::class => [
            ['action' => 'nc_db_event/order.purchase', 'transformer' => $renewalTransformerCallback],
          ],
        ];
    }

    public function shouldLoad() : bool
    {
        return $this->canActivate() && version_compare(
            $this->container->get(VersionProvider::class)->getVersion(),
            '1.3',
            '>='
          );
    }

    public function getIsActive() : bool
    {
        return $this->isActive;
    }

    /**
     * @inheritDoc
     * @see \Siren\Transactions\Service\Listeners\RegisterTransactionSources::handle()
     */
    public function getTransactionSources(): array
    {
        return ['nc_order' => 'North Commerce'];
    }

    public function load() : void
    {
        $this->isActive = true;
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::CouponPanels, fn() => $this->container->get(CouponAdminService::class)->init()));
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(ProductAdminService::class)->init()));
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'nc';
    }

    public function getRootPath(): string
    {
        return SIREN_NORTHCOMMERCE_ROOT;
    }
}