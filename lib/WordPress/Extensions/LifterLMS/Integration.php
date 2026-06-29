<?php

namespace Siren\WordPress\Extensions\LifterLMS;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Interfaces\Extension;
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

class Integration implements Extension, HasEventBindings, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources
{
    use HasSettableContainer;

    /**
     * @var bool
     */
    protected bool $isActive = false;

    public function getEventBindings(): array
    {
        $saleTransformerCallback = fn($order) => $this->container->get(TransactionTransformerService::class)->getSaleTriggeredEvent($order);
        $renewalTransformerCallback = fn($orderId) => $this->container->get(RenewalTransformerService::class)->getTransactionCompletedEvent($orderId);

        $transactionCompletedTransformer = fn($orderId) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEvent($orderId);

        $refundTransformerCallback = fn($orderId) => $this->container->get(TransactionRefundTransformerService::class)->createRefundEventForOrder($orderId);

        return [
            SaleTriggered::class => [
                ['action' => 'lifterlms_new_pending_order', 'transformer' => $saleTransformerCallback],
            ],
            TransactionCompleted::class => [
                ['action' => 'lifterlms_order_status_completed', 'transformer' => $transactionCompletedTransformer],
            ],
            RefundTriggered::class => [
                ['action' => 'lifterlms_order_status_refunded', 'transformer' => $refundTransformerCallback],
            ],

            // CouponApplied event is handled in the sale transformer because Lifter doesn't have a way to detect when a coupon is applied during checkout.

            StudentCompletedLesson::class => [
                ['action' => 'lifterlms_lesson_completed', 'transformer' => fn(int $userId, int $lessonId) => $this->container->get(LessonCompleteTransformerService::class)->getArgs($userId, $lessonId)],
            ],

            StudentCompletedCourse::class => [
                ['action' => 'lifterlms_course_completed', 'transformer' => fn(int $userId, int $courseId) => $this->container->get(CourseCompleteTransformerService::class)->getArgs($userId, $courseId)]
            ],

            RenewalTriggered::class => [
                ['action' => 'lifterlms_order_status_active', 'transformer' => $renewalTransformerCallback]
            ]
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
        add_action('plugins_loaded', fn() => $this->container->get(CouponAdminService::class)->init());
        add_action('plugins_loaded', fn() => $this->container->get(CourseAdminService::class)->init());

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

    public function getSupports(): array
    {
        return [
            Features::Coupons,
            Features::Courses,
            Features::Lessons,
            Features::Renewals,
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
        return ['llms_order' => 'LifterLMS'];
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