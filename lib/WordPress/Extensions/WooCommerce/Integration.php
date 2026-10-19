<?php

namespace Siren\WordPress\Extensions\WooCommerce;

use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Core\Facades\Logger;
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
use Siren\WordPress\Extensions\WooCommerce\Listeners\LogToWooCommerceLogger;
use Siren\WordPress\Extensions\WooCommerce\Services\ApprovalTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\CouponAdminService;
use Siren\WordPress\Extensions\WooCommerce\Services\CouponTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\ProductAdminService;
use Siren\WordPress\Extensions\WooCommerce\Services\RenewalTransformerService;
use Siren\WordPress\Extensions\WooCommerce\Services\TransactionLocatorService;
use Siren\WordPress\Extensions\WooCommerce\Services\TransactionTransformerService;
use WC_Subscription;

/**
 * Sales, coupons, refunds and renewals from WooCommerce.
 *
 * Store credit at the checkout is an Essentials feature. It loads as
 * {@see \Siren\WordPress\Extensions\WooCommerce\StoreCredit\StoreCreditAddOn}
 * on the editions that ship it.
 */
class Integration implements Extension, AcceptsAddOns, HasEventBindings, HasListeners, HasClassDefinitions, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources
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

        $triggers = [
            SaleTriggered::class => [
                ['action' => 'woocommerce_new_order', 'transformer' => $saleTransformerCallback],
                ['action' => 'woocommerce_order_status_processing', 'transformer' => $saleTransformerCallback],
                ['action' => 'woocommerce_order_status_completed', 'transformer' => $saleTransformerCallback],
            ],
            CouponApplied::class => [
                ['action' => 'woocommerce_applied_coupon', 'transformer' => $couponTransformerCallback]
            ],
            TransactionCompleted::class => [
                ['action' => 'woocommerce_order_status_completed', 'transformer' => $transactionCompletedTransformer],
            ],
            RefundTriggered::class => [
                ['action' => 'woocommerce_order_status_completed_to_failed', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_completed_to_cancelled', 'transformer' => $refundTransformerCallback],
                ['action' => 'woocommerce_order_status_completed_to_refunded', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-completed_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-pending_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-processing_to_trash', 'transformer' => $refundTransformerCallback],
                ['action' => 'wc-on-hold_to_trash', 'transformer' => $refundTransformerCallback],
            ]
        ];

        // Add Subscription support, if enabled.
        if (class_exists(WC_Subscription::class)) {
            $triggers[RenewalTriggered::class] = [
                ['action' => 'woocommerce_subscription_renewal_payment_complete', 'transformer' => $renewalTransformerCallback],
            ];
        }

        return $triggers;
    }

    /** @inheritDoc */
    public function getListeners(): array
    {
        return [
            ItemLogged::class => LogToWooCommerceLogger::class,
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
                Logger::logException($e);
                return;
            }

            if ($collaborator) {
                add_filter('woocommerce_prevent_admin_access', '__return_false');
            }
        });
    }

    public function getSupports(): array
    {
        $supports = [
            Features::Coupons,
            Features::ManualOrdering,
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
}
