<?php

namespace Siren\Engagements\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;

/**
 * Contributes the engagement-trigger and engagement-calculation registries
 * to the Utilities status report (the Siren debug menu).
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterEngagementStatusContributors implements CanHandle
{
    public function __construct(
        protected EngagementTriggerStrategyProviderService    $engagementTriggers,
        protected EngagementCalculationStrategyProviderService $engagementCalculations,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'engagement-triggers',
            'Engagement triggers',
            fn (): array => $this->engagementTriggers->getAll(),
        ));

        $event->addContributor(new RegistryStatusContributor(
            'engagement-calculations',
            'Engagement calculation strategies',
            fn (): array => $this->engagementCalculations->getAll(),
        ));
    }
}
