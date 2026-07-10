<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;

/**
 * Contributes Programs registries (post-conversion actions) to the Utilities status report.
 *
 * The post-conversion-action registry is empty on Lite installs and gets at least one
 * strategy on Essentials. Surfacing it on the status panel gives operators a quick way to
 * see whether the registry initialized correctly and which strategies are bound.
 *
 * Listens to {@see StatusReportRequested}.
 */
class RegisterProgramsStatusContributors implements CanHandle
{
    public function __construct(
        protected PostConversionActionStrategyProvider $postConversionActions,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'post-conversion-actions',
            'Post-conversion actions',
            fn (): array => $this->postConversionActions->getAll(),
        ));
    }
}
