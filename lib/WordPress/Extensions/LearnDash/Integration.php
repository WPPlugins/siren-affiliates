<?php

namespace Siren\WordPress\Extensions\LearnDash;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Traits\ShowsStoreFeatures;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\LMS\Core\Events\StudentCompletedLesson;
use Siren\WordPress\Extensions\LearnDash\Services\ApprovalTransformerService;
use Siren\WordPress\Extensions\LearnDash\Services\CourseAdminService;
use Siren\WordPress\Extensions\LearnDash\Services\CourseCompleteTransformerService;
use Siren\WordPress\Extensions\LearnDash\Services\LessonCompleteTransformerService;
use Siren\WordPress\Extensions\LearnDash\Services\TransactionTransformerService;

class Integration implements Extension, HasEventBindings, HasLoadCondition, CanSetContainer, Loadable
{
    use HasSettableContainer;
    use ShowsStoreFeatures;

    /**
     * @var bool
     */
    protected bool $isActive = false;

    public function getEventBindings(): array
    {
        $saleTransformerCallback = fn(int $transactionId) => $this->container->get(TransactionTransformerService::class)->getSaleTriggeredEvent($transactionId);

        $transactionCompletedTransformer = fn(int $transactionId) => $this->container->get(ApprovalTransformerService::class)->getTransactionCompletedEvent($transactionId);

        return [
            // LearnDash transactions are created after successful payment, so SaleTriggered and TransactionCompleted
            // both fire on the same hook. SaleTriggered must be listed first so the mapping exists when
            // TransactionCompleted runs.
            SaleTriggered::class => [
                ['action' => 'learndash_transaction_created', 'transformer' => $saleTransformerCallback],
            ],
            TransactionCompleted::class => [
                ['action' => 'learndash_transaction_created', 'transformer' => $transactionCompletedTransformer],
            ],
            StudentCompletedLesson::class => [
                ['action' => 'learndash_lesson_completed', 'transformer' => fn(array $data) => $this->container->get(LessonCompleteTransformerService::class)->getArgs($data)],
            ],
            StudentCompletedCourse::class => [
                ['action' => 'learndash_course_completed', 'transformer' => fn(array $data) => $this->container->get(CourseCompleteTransformerService::class)->getArgs($data)],
            ],
        ];
    }

    public function getName(): string
    {
        return 'LearnDash';
    }

    public function getDescription(): string
    {
        return 'Makes it possible to award engagements for actions within LearnDash';
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function canActivate(): bool
    {
        return class_exists('SFWD_LMS');
    }

    public function load(): void
    {
        $this->isActive = true;
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(CourseAdminService::class)->init()));
    }

    public function getSupports(): array
    {
        return [
            Features::Courses,
            Features::Lessons,
        ];
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public static function getId(): string
    {
        return 'ld';
    }

    public function getRootPath(): string
    {
        return SIREN_LEARNDASH_ROOT;
    }
}
