<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\SirenEnvStatusContributor;

/**
 * Attaches the baseline environment contributor to every status report.
 *
 * Platform layers (WordPress, SaaS) add their own contributors via similar
 * listeners.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterCoreStatusContributors implements CanHandle
{
    public function __construct(
        protected SirenEnvStatusContributor $env,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }
        $event->addContributor($this->env);
    }
}
