<?php

namespace Siren\WordPress\Extensions\LifterLMS;

use Siren\Products\Core\Interfaces\HasProductRecords;
use Siren\WordPress\Extensions\Core\Products\PostTypeProducts;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Coupons\Core\Interfaces\HasCouponRecords;
use Siren\WordPress\Extensions\LifterLMS\Services\CouponRecordTransformerService;
use Siren\WordPress\Integration\Services\PostCouponRecords;
use Siren\WordPress\Integration\Customers\AccountCustomerTransformers;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Traits\ShowsStoreFeatures;
use Siren\Extensions\Core\Interfaces\AcceptsAddOns;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Extensions\Core\Traits\HasAddOns;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\LMS\Core\Events\StudentCompletedLesson;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\WordPress\Extensions\LifterLMS\Services\ApprovalTransformerService;
use Siren\WordPress\Extensions\LifterLMS\Services\CouponAdminService;
use Siren\WordPress\Extensions\LifterLMS\Services\CourseAdminService;
use Siren\WordPress\Extensions\LifterLMS\Services\CourseCompleteTransformerService;
use Siren\WordPress\Extensions\LifterLMS\Services\LessonCompleteTransformerService;
use Siren\WordPress\Extensions\LifterLMS\Services\RenewalTransformerService;
use Siren\WordPress\Extensions\LifterLMS\Services\TransactionRefundTransformerService;
use Siren\WordPress\Extensions\LifterLMS\Services\TransactionTransformerService;

/**
 * Sales, refunds, renewals and course progress from LifterLMS.
 *
 * Store credit at the checkout is an Essentials feature. It loads as
 * {@see \Siren\WordPress\Extensions\LifterLMS\StoreCredit\StoreCreditAddOn}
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
        $saleTransformerCallback = fn($order) => $this->container->get(TransactionTransformerService::class)->getSaleTriggeredEvent($order);
        $renewalTransformerCallback = fn($transaction) => $this->container->get(RenewalTransformerService::class)->getRenewalTriggeredEvent($transaction);

        $transactionCompletedTransformer = fn($order) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEvent($order);
        $paymentCompletedTransformer = fn($transaction) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEventForPayment($transaction);

        $refundTransformerCallback = fn($orderId) => $this->container->get(TransactionRefundTransformerService::class)->createRefundEventForOrder($orderId);
        $paymentRefundTransformerCallback = fn($transaction) => $this->container->get(TransactionRefundTransformerService::class)->createRefundEventForTransaction($transaction);

        return [
            ...$this->productRecords()->bindings(),
            SaleTriggered::class => [
                ['action' => 'lifterlms_new_pending_order', 'transformer' => $saleTransformerCallback],
            ],

            // The buyer is always a WordPress account.
            CustomerIdentified::class => [
                ['action' => 'lifterlms_new_pending_order', 'transformer' => fn($order) => $this->container->get(AccountCustomerTransformers::class)->purchased(
                    is_object($order) && method_exists($order, 'get') ? $order->get('user_id') : null
                )],
            ],

            // Every payment LifterLMS takes on a recurring order is a
            // transaction of its own. The ones after the first renew the sale.
            // Bound before TransactionCompleted, which completes the renewal
            // on the same hook, so the renewal is recorded first.
            RenewalTriggered::class => [
                ['action' => 'lifterlms_transaction_status_succeeded', 'transformer' => $renewalTransformerCallback]
            ],

            // A one-time order completes when LifterLMS completes it. A
            // recurring order turns active instead and never completes, so its
            // sale and each renewal complete when their payment succeeds.
            TransactionCompleted::class => [
                ['action' => 'lifterlms_order_status_completed', 'transformer' => $transactionCompletedTransformer],
                ['action' => 'lifterlms_transaction_status_succeeded', 'transformer' => $paymentCompletedTransformer],
            ],
            RefundTriggered::class => [
                // Only an order set to refunded by hand. A refunded payment
                // raises its own refund below: the sale's for the first
                // payment, the renewal's for a later one.
                ['action' => 'lifterlms_order_status_refunded', 'transformer' => $refundTransformerCallback],
                ['action' => 'lifterlms_transaction_status_refunded', 'transformer' => $paymentRefundTransformerCallback],
            ],

            // CouponApplied event is handled in the sale transformer because Lifter doesn't have a way to detect when a coupon is applied during checkout.

            // Every coupon the store saves, so Siren's coupon records list it
            // and follow its renames, trashes and restores. A new coupon's
            // first save raises CouponCreated through the same transformer.
            CouponUpdated::class => [
                ['action' => 'save_post_llms_coupon', 'transformer' => fn($postId, $post, $update) => $this->container->get(CouponRecordTransformerService::class)->saved($postId, $post, $update)],
            ],
            CouponDeleted::class => [
                ['action' => 'before_delete_post', 'transformer' => fn($postId) => $this->container->get(CouponRecordTransformerService::class)->deleted($postId)],
            ],

            StudentCompletedLesson::class => [
                ['action' => 'lifterlms_lesson_completed', 'transformer' => fn(int $userId, int $lessonId) => $this->container->get(LessonCompleteTransformerService::class)->getArgs($userId, $lessonId)],
            ],

            StudentCompletedCourse::class => [
                ['action' => 'lifterlms_course_completed', 'transformer' => fn(int $userId, int $courseId) => $this->container->get(CourseCompleteTransformerService::class)->getArgs($userId, $courseId)]
            ],

        ];
    }

    public function getName(): string
    {
        return 'LifterLMS';
    }

    public function getDescription(): string
    {
        return 'Makes it possible to award engagements for actions within LifterLMS';
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function canActivate(): bool
    {
        return class_exists('LifterLMS');
    }

    public function load(): void
    {
        $this->isActive = true;
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::CouponPanels, fn() => $this->container->get(CouponAdminService::class)->init()));
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(CourseAdminService::class)->init()));

        add_action('admin_menu', function () {
            if ($this->canRemoveLifterLMSSidebarMenu()) {
                remove_menu_page('lifterlms');
            }
        });
    }

    /**
     * Remove LifterLMS sidebar menu if user doesn't have the right capabilities.
     *
     * @return bool
     */
    public function canRemoveLifterLMSSidebarMenu(): bool
    {
        $current_user = wp_get_current_user();
        $capabilities = $current_user->allcaps;
        $allowed_roles = ['manage_lifterlms', 'view_lifterlms_reports', 'edit_courses'];

        if (array_intersect_key(array_flip($allowed_roles), $capabilities)) {
            return false;
        }

        return true;
    }

    /**
     * @inheritDoc
     *
     * @return array<class-string, class-string> Map of event class to listener class.
     */
    public function getListeners(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     *
     * @return array<class-string, class-string> Map of concrete class to the interface it binds.
     */
    public function getClassDefinitions(): array
    {
        return [];
    }

    public function getSupports(): array
    {
        return [
            Features::Coupons,
            // Each purchase names its buyer's account.
            Features::Customers,
            Features::Courses,
            Features::Lessons,
            Features::Products,
            Features::Renewals,
            ...$this->getAddOnSupports(),
        ];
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
        return [
            RenewalTransformerService::ORDER_TYPE => 'LifterLMS',
            // A renewal is recorded against the recurring payment's transaction.
            RenewalTransformerService::TRANSACTION_TYPE => 'LifterLMS',
        ];
    }

    public static function getId(): string
    {
        return 'llms';
    }

    public function getRootPath(): string
    {
        return SIREN_LLMS_ROOT;
    }

    /**
     * The store's courses and memberships. LifterLMS keeps a SKU on each access plan, so a product takes one only when all its plans share it.
     */
    protected function productRecords(): PostTypeProducts
    {
        return new PostTypeProducts('llms', ['course', 'llms_membership'], fn(\WP_Post $post): string => self::sharedPlanSku($post->ID));
    }

    public function getProductIntegration(): string
    {
        return 'llms';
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

    /**
     * The SKU every access plan of a course or membership shares, or empty
     * when its plans disagree, one has none, or it has no plan.
     */
    public static function sharedPlanSku(int $postId): string
    {
        $product = function_exists('llms_get_post') ? llms_get_post($postId) : null;

        if (!is_object($product) || !method_exists($product, 'get_access_plans')) {
            return '';
        }

        $skus = [];
        foreach ((array) $product->get_access_plans() as $plan) {
            $skus[] = is_object($plan) && method_exists($plan, 'get') ? trim((string) $plan->get('sku')) : '';
        }

        $skus = array_values(array_unique($skus));

        return count($skus) === 1 ? $skus[0] : '';
    }
}
