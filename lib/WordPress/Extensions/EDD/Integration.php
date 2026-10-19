<?php

namespace Siren\WordPress\Extensions\EDD;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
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
use Siren\Extensions\Core\Interfaces\AcceptsAddOns;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Extensions\Core\Traits\HasAddOns;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\WordPress\Extensions\EDD\Transformers\SaleTriggeredTransformer;
use Siren\WordPress\Extensions\EDD\Transformers\RefundTriggeredTransformer;
use Siren\WordPress\Extensions\EDD\Transformers\TransactionCompletedTransformer;
use Siren\WordPress\Extensions\EDD\Transformers\RenewalTriggeredTransformer;
use Siren\WordPress\Extensions\EDD\Transformers\CouponAppliedTransformer;
use Siren\WordPress\Extensions\EDD\Services\CouponAdminService;
use Siren\WordPress\Extensions\EDD\Services\ProductAdminService;

/**
 * Sales, discounts, refunds and renewals from Easy Digital Downloads.
 *
 * Store credit at the checkout is an Essentials feature. It loads as
 * {@see \Siren\WordPress\Extensions\EDD\StoreCredit\StoreCreditAddOn}
 * on the editions that ship it.
 */
class Integration implements Extension, AcceptsAddOns, HasEventBindings, HasListeners, HasClassDefinitions, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources
{
    use HasSettableContainer;
    use ShowsStoreFeatures;
    use HasAddOns;

    protected bool $isActive = false;

    public function getName() : string
    {
        return 'Easy Digital Downloads';
    }

    public function getDescription() : string
    {
        return 'Makes it possible to award engagements for actions within EDD';
    }

    public function canActivate() : bool
    {
        return class_exists('Easy_Digital_Downloads');
    }

    public function getSupports() : array
    {
        return [
          Features::Coupons,
          Features::ManualOrdering,
          Features::Renewals,
          ...$this->getAddOnSupports(),
        ];
    }

    public function getEventBindings() : array
    {
        $saleTransformerCallback = fn($orderId, $orderData) => $this->container->get(
          SaleTriggeredTransformer::class
        )->getSaleTriggeredEvent($orderId, $orderData);

        $transactionCompletedTransformer = fn($orderId, $payment, $customer) => $this->container->get(
          TransactionCompletedTransformer::class
        )->getTransactionCompletedEvent($orderId, $payment, $customer);

        $renewalTransformerCallback = fn($subscriptionId, $expiration, $subscription, $paymentId) => $this->container->get(
          RenewalTriggeredTransformer::class
        )->getTransactionCompletedEvent($subscriptionId, $expiration, $subscription, $paymentId);

        $couponTransformerCallback = fn($couponCode, $discounts) => $this->container->get(
          CouponAppliedTransformer::class
        )->getCouponAppliedEvent($couponCode, $discounts);

        $refundTransformerCallback = fn($payment) => $this->container->get(
          RefundTriggeredTransformer::class
        )->getRefundTriggeredEvent($payment);

        return [
          SaleTriggered::class => [
            ['action' => 'edd_insert_payment', 'transformer' => $saleTransformerCallback],
            ['action' => 'edd_post_add_manual_order', 'transformer' => $saleTransformerCallback],
          ],

          CouponApplied::class => [
            ['action' => 'edd_cart_discount_set', 'transformer' => $couponTransformerCallback],
          ],

          TransactionCompleted::class => [
            ['action' => 'edd_complete_purchase', 'transformer' => $transactionCompletedTransformer],
          ],

          RefundTriggered::class  => [
            ['action' => 'edd_post_refund_payment', 'transformer' => $refundTransformerCallback],
          ],

            /**
             * `edd_recurring_record_payment` action is a part of `Recurring Payments` extension for EDD.
             * This extension adds subscription functionality to EDD, including managing recurring payments, subscriptions, and related events like renewals
             */
          RenewalTriggered::class => [
            ['action' => 'edd_subscription_post_renew', 'transformer' => $renewalTransformerCallback],
          ],
        ];
    }

    public function shouldLoad() : bool
    {
        return $this->canActivate();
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
        return ['edd_order' => 'Easy Digital Downloads'];
    }

    public function load() : void
    {
        $this->isActive = true;
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(ProductAdminService::class)->init()));
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::CouponPanels, fn() => $this->container->get(CouponAdminService::class)->init()));
    }

    /**
     * @inheritDoc
     * @return array<class-string, class-string> Map of event class to listener class.
     */
    public function getListeners(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     * @return array<class-string, class-string> Map of concrete class to the interface it binds.
     */
    public function getClassDefinitions(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'edd';
    }

    public function getRootPath(): string
    {
        return SIREN_EDD_ROOT;
    }
}