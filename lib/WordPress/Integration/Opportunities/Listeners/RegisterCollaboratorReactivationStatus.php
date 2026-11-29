<?php

namespace Siren\WordPress\Integration\Opportunities\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Service\Contributors\CollaboratorReactivationStatusContributor;
use Siren\Utilities\Core\Events\StatusReportRequested;

/**
 * Adds the line for the job that sets back opportunities set aside at
 * sign-in to the Status & Repair screen.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterCollaboratorReactivationStatus implements CanHandle
{
    public function __construct(protected CollaboratorReactivationStatusContributor $contributor)
    {
    }

    /**
     * @param StatusReportRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addContributor($this->contributor);
    }
}
