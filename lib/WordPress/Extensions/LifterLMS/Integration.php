<?php

namespace Siren\WordPress\Extensions\LifterLMS;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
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
        $saleTransformerCallback = fn($order) => $this->container->get(TransactionTransformerService::class)->getSaleTriggeredEvent($order);
        $renewalTransformerCallback = fn($transaction) => $this->container->get(RenewalTransformerService::class)->getRenewalTriggeredEvent($transaction);

        $transactionCompletedTransformer = fn($order) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEvent($order);
        $paymentCompletedTransformer = fn($transaction) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEventForPayment($transaction);

        $refundTransformerCallback = fn($orderId) => $this->container->get(TransactionRefundTransformerService::class)->createRefundEventForOrder($orderId);
        $paymentRefundTransformerCallback = fn($transaction) => $this->container->get(TransactionRefundTransformerService::class)->createRefundEventForTransaction($transaction);

        return [
            SaleTriggered::class => [
                ['action' => 'lifterlms_new_pending_order', 'transformer' => $saleTransformerCallback],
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
            Features::Courses,
            Features::Lessons,
            Features::Renewals,
            ...$this->getAddOnSupports(),
        ];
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
}