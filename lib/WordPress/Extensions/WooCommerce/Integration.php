<?php

namespace Siren\WordPress\Extensions\WooCommerce;

use Siren\Products\Core\Interfaces\HasProductRecords;
use Siren\WordPress\Extensions\WooCommerce\Services\WooCommerceProducts;
use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Collaborators\Core\Facades\Collaborators;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Events\CouponApplied;
use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Coupons\Core\Interfaces\HasCouponRecords;
use Siren\WordPress\Extensions\WooCommerce\Services\CouponRecordTransformerService;
use Siren\WordPress\Integration\Services\PostCouponRecords;
use Siren\Commerce\Events\PartialRefundReceived;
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
use Siren\WordPress\Extensions\WooCommerce\Listeners\LogToWooCommerceLogger;
use Siren\WordPress\Extensions\WooCommerce\Services\ApprovalTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\CouponAdminService;
use Siren\WordPress\Extensions\WooCommerce\Services\CouponTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\ProductAdminService;
use Siren\WordPress\Extensions\WooCommerce\Services\RenewalTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\RefundTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\TransactionLocatorService;
use Siren\WordPress\Extensions\WooCommerce\Services\TransactionTransformerService;
use Siren\Configs\Core\Events\CurrencyRegistryInitiated;
use Siren\WordPress\Extensions\WooCommerce\Listeners\RegisterWooCommerceStoreCurrency;
use WC_Subscription;

/**
 * Sales, coupons, refunds and renewals from WooCommerce.
 *
 * Store credit at the checkout is an Essentials feature. It loads as
 * {@see \Siren\WordPress\Extensions\WooCommerce\StoreCredit\StoreCreditAddOn}
 * on the editions that ship it.
 */
class Integration implements Extension, AcceptsAddOns, HasEventBindings, HasListeners, HasClassDefinitions, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources, HasCouponRecords, HasProductRecords
{
    use HasSettableContainer;
    use ShowsStoreFeatures;
    use HasAddOns;

    /**
     * @var bool
     */
    protected bool $isActive = false;

    public function getEventBindings(): array
    {
        $saleTransformerCallback = fn($orderId) => $this->container->get(TransactionTransformerService::class)->getSaleTriggeredEvent($orderId);

        $transactionCompletedTransformer = fn($orderId) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEvent($orderId);

        $renewalTransformerCallback = fn($subscription, $orderId) => $this->container->get(RenewalTransformerService::class)->getTransactionCompletedEvent($subscription, $orderId);

        $couponTransformerCallback = fn($couponCode) => $this->container->get(CouponTransformerService::class)->getCouponUsedEvent($couponCode);

        $refundTransformerCallback = fn($orderId) => $this->container->get(TransactionLocatorService::class)->createRefundEventForOrder($orderId);

        $partialRefundTransformerCallback = fn($orderId, $refundId) => $this->container->get(RefundTransformerService::class)->getPartialRefundEvent($orderId, $refundId);

        $customerTransformerCallback = fn($order) => $this->container->get(\Siren\WordPress\Extensions\WooCommerce\Services\CustomerTransformerService::class)->getCustomerIdentifiedEvent($order);
        $coupons = fn(): CouponRecordTransformerService => $this->container->get(CouponRecordTransformerService::class);

        $triggers = [
            SaleTriggered::class => [
                ['action' => 'woocommerce_new_order', 'transformer' => $saleTransformerCallback],
                ['action' => 'woocommerce_order_status_processing', 'transformer' => $saleTransformerCallback],
                ['action' => 'woocommerce_order_status_completed', 'transformer' => $saleTransformerCallback],
            ],
            CouponApplied::class => [
                ['action' => 'woocommerce_applied_coupon', 'transformer' => $couponTransformerCallback]
            ],
            // The shopper behind a checkout, in their own checkout request:
            // the classic checkout, and the block checkout.
            \Siren\Commerce\Events\CustomerIdentified::class => [
                ['action' => 'woocommerce_checkout_order_processed', 'transformer' => $customerTransformerCallback],
                ['action' => 'woocommerce_store_api_checkout_order_processed', 'transformer' => $customerTransformerCallback],
            ],
            // Every coupon WooCommerce saves, however it was made, so Siren's
            // coupon records list it and follow its renames and deletes.
            CouponCreated::class => [
                ['action' => 'woocommerce_new_coupon', 'transformer' => fn($couponId, $coupon) => $coupons()->created($couponId, $coupon)],
            ],
            CouponUpdated::class => [
                ['action' => 'woocommerce_update_coupon', 'transformer' => fn($couponId, $coupon) => $coupons()->updated($couponId, $coupon)],
                ['action' => 'untrashed_post', 'transformer' => fn($postId) => $coupons()->restoredPost($postId)],
            ],
            CouponDeleted::class => [
                ['action' => 'woocommerce_trash_coupon', 'transformer' => fn($couponId) => $coupons()->deleted($couponId)],
                ['action' => 'woocommerce_delete_coupon', 'transformer' => fn($couponId) => $coupons()->deleted($couponId)],
                ['action' => 'trashed_post', 'transformer' => fn($postId) => $coupons()->trashedPost($postId)],
            ],
            TransactionCompleted::class => [
                ['action' => 'woocommerce_order_status_completed', 'transformer' => $transactionCompletedTransformer],
            ],
            RefundTriggered::class => [
                ['action' => 'woocommerce_order_status_completed_to_failed', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_completed_to_cancelled', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_completed_to_refunded', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_processing_to_cancelled', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_processing_to_refunded', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_on-hold_to_cancelled', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_on-hold_to_refunded', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-completed_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-pending_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-processing_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-on-hold_to_trash', 'transformer' => $refundTransformerCallback],
            ],
            // A refund that leaves part of the order. The refund of what is
            // left fires woocommerce_order_fully_refunded instead and moves
            // the order to refunded, which the status hooks above handle.
            PartialRefundReceived::class => [
                ['action' => 'woocommerce_order_partially_refunded', 'transformer' => $partialRefundTransformerCallback],
            ],
        ];

        // Add Subscription support, if enabled.
        if (class_exists(WC_Subscription::class)) {
            $triggers[RenewalTriggered::class] = [
                ['action' => 'woocommerce_subscription_renewal_payment_complete', 'transformer' => $renewalTransformerCallback],
            ];
        }

        return [...$triggers, ...$this->productRecords()->bindings()];
    }

    /** @inheritDoc */
    public function getListeners(): array
    {
        return [
            // The store's own symbol, position and decimals become the currency's definition.
            CurrencyRegistryInitiated::class => RegisterWooCommerceStoreCurrency::class,
            ItemLogged::class => LogToWooCommerceLogger::class,
            // Earlier sales of variations move from the parent product to
            // the variation, once.
            \Siren\Vendor\PHPNomad\Core\Events\Ready::class => \Siren\WordPress\Extensions\WooCommerce\Listeners\SendVariationSaleLines::class,
        ];
    }

    /** @inheritDoc */
    public function getClassDefinitions(): array
    {
        return [];
    }

    public function getName(): string
    {
        return 'WooCommerce';
    }

    public function getDescription(): string
    {
        return 'Makes it possible to award engagements for actions within WooCommerce';
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function canActivate(): bool
    {
        return class_exists('WooCommerce');
    }

    public function load(): void
    {
        $this->isActive = true;
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::CouponPanels, fn() => $this->container->get(CouponAdminService::class)->init()));
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(ProductAdminService::class)->init()));
        add_action('plugins_loaded', function () {
            //TODO: Probably should put this fetching methodology in a service.
            // It's also used in SetupCollaboratorAdmin::getCollaborator()
            $user = wp_get_current_user();

            try {
                $collaborator = Collaborators::getCollaboratorFromUserId($user->ID);
            } catch (RecordNotFoundException $e) {
                return;
            } catch (DatastoreErrorException $e) {
                $this->container->get(LoggerStrategy::class)->logException($e);
                return;
            }

            if (self::isFoundCollaborator($collaborator)) {
                add_filter('woocommerce_prevent_admin_access', '__return_false');
            }
        });
    }

    /**
     * Whether the site found a collaborator for the signed-in user, to let
     * them into wp-admin. A site connected to Siren Cloud is also answered,
     * for a shopper whose account maps to a collaborator it has no
     * association with, with the id alone and every other field empty, so its
     * checkout can read their credit (docs/architecture/enrollers-cloud-buyers.md).
     * That answer says the store may read credit, never that the person is
     * one of the store's collaborators, so it grants nothing here: a real
     * record always has a status. Nor does a record only points pay.
     */
    public static function isFoundCollaborator(mixed $collaborator): bool
    {
        return $collaborator instanceof Collaborator && $collaborator->isForCollaboratorScreens();
    }

    public function getSupports(): array
    {
        $supports = [
            Features::Coupons,
            // Each sale names its customer, by account or billing email.
            Features::Customers,
            Features::ManualOrdering,
            Features::Products,
        ];

        if(class_exists('WC_Subscriptions')){
            $supports[] = Features::Renewals;
        }

        return [...$supports, ...$this->getAddOnSupports()];
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public function getCouponIntegration(): string
    {
        return CouponRecordTransformerService::INTEGRATION;
    }

    /** @inheritDoc */
    public function listCoupons(int $offset, int $limit): array
    {
        return $this->container->get(PostCouponRecords::class)->page(CouponRecordTransformerService::POST_TYPE, $offset, $limit);
    }

    /**
     * @inheritDoc
     * @see \Siren\Transactions\Service\Listeners\RegisterTransactionSources::handle()
     */
    public function getTransactionSources(): array
    {
        return ['wc_order' => 'WooCommerce'];
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'wc';
    }

    public function getRootPath(): string
    {
        return SIREN_WOOCOMMERCE_ROOT;
    }

    /**
     * The store's products, recorded from WooCommerce's own product hooks.
     */
    protected function productRecords(): WooCommerceProducts
    {
        return new WooCommerceProducts();
    }

    public function getProductIntegration(): string
    {
        return WooCommerceProducts::INTEGRATION;
    }

    public function countProductRecords(): int
    {
        return $this->productRecords()->count();
    }

    /** @inheritDoc */
    public function getProductRecords(int $offset, int $limit): array
    {
        return $this->productRecords()->page($offset, $limit);
    }
}
