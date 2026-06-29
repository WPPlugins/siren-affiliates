<?php
namespace Siren\Metrics\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Metrics\Core\Events\MetricTypeRegistryInitiated;
use Siren\Metrics\Core\Interfaces\MetricTriggerStrategy;
use Siren\Metrics\Core\TriggerStrategies\BoundCouponUsed;
use Siren\Metrics\Core\TriggerStrategies\BoundPostUsed;
use Siren\Metrics\Core\TriggerStrategies\CollaboratorFormSubmitted;
use Siren\Metrics\Core\TriggerStrategies\CollaboratorProductSold;
use Siren\Metrics\Core\TriggerStrategies\CourseCompleted;
use Siren\Metrics\Core\TriggerStrategies\LessonCompleted;
use Siren\Metrics\Core\TriggerStrategies\Manual;
use Siren\Metrics\Core\TriggerStrategies\ReferredSiteVisit;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

/**
 * @implements CanHandle<MetricTypeRegistryInitiated>
 */
class RegisterCoreMetricTriggerStrategies implements CanHandle
{
    protected ExtensionRegistryService $extensionRegistryService;

    public function __construct(ExtensionRegistryService $extensionRegistryService)
    {
        $this->extensionRegistryService = $extensionRegistryService;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if ($event instanceof MetricTypeRegistryInitiated) {
            $event->addStrategy(ReferredSiteVisit::class);
            $event->addStrategy(BoundPostUsed::class);
            $event->addStrategy(CollaboratorProductSold::class);
            $event->addStrategy(Manual::class);
            $this->addStrategyIfSupported($event, CollaboratorFormSubmitted::class, Features::Forms);
            $this->addStrategyIfSupported($event, BoundCouponUsed::class, Features::Coupons);
            $this->addStrategyIfSupported($event, CourseCompleted::class, Features::Courses);
            $this->addStrategyIfSupported($event, LessonCompleted::class, Features::Lessons);
        }
    }

    /**
     * Adds the specified strategy if any of the active integrations support it.
     *
     * @param MetricTypeRegistryInitiated $event
     * @param class-string<MetricTriggerStrategy> $strategy
     * @param string $feature
     * @param string ...$features
     * @return void
     */
    protected function addStrategyIfSupported(MetricTypeRegistryInitiated $event, string $strategy, string $feature, string ...$features)
    {
        if ($this->extensionRegistryService->extensionsSupportFeatures($feature, ...$features)) {
            $event->addStrategy($strategy);
        }
    }
}