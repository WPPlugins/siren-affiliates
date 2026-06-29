<?php

namespace Siren\Incentives\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;

/**
 * Contributes Incentives registries (types + resolvers) to the Utilities status
 * report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterIncentiveStatusContributors implements CanHandle
{
    public function __construct(
        protected IncentiveStorageService $incentives,
        protected IncentiveResolverStorageService $incentiveResolvers,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'incentives',
            'Incentive types',
            fn (): array => $this->incentives->getAll(),
        ));

        $event->addContributor(new RegistryStatusContributor(
            'incentive-resolvers',
            'Incentive resolvers',
            fn (): array => $this->incentiveResolvers->getResolvers(),
        ));
    }
}
