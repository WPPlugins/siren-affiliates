<?php

namespace Siren\Engagements\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\EngagementTriggerRegistryInitiated;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy;
use Siren\Engagements\Core\TriggerStrategies\BoundCouponUsed;
use Siren\Engagements\Core\TriggerStrategies\Manual;
use Siren\Engagements\Core\TriggerStrategies\ReferredSiteVisit;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

/**
 * @implements CanHandle<EngagementTriggerRegistryInitiated>
 */
class RegisterCoreEngagementTriggerStrategies implements CanHandle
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
        if ($event instanceof EngagementTriggerRegistryInitiated) {
            $event->addStrategy(ReferredSiteVisit::class);
            $event->addStrategy(Manual::class);

            $this->addStrategyIfSupported($event, BoundCouponUsed::class, Features::Coupons);
        }
    }

    /**
     * Adds the specified strategy if any of the active integrations support it.
     *
     * @param EngagementTriggerRegistryInitiated $event
     * @param class-string<EngagementTriggerStrategy> $strategy
     * @param string $feature
     * @param string ...$features
     * @return void
     */
    protected function addStrategyIfSupported(EngagementTriggerRegistryInitiated $event, string $strategy, string $feature, string ...$features)
    {
        if ($this->extensionRegistryService->extensionsSupportFeatures($feature, ...$features)) {
            $event->addStrategy($strategy);
        }
    }
}