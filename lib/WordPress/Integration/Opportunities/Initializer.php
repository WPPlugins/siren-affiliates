<?php

namespace Siren\WordPress\Integration\Opportunities;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Opportunities\Core\Tasks\ReactivateCollaboratorOpportunitiesBatch;
use Siren\Opportunities\Service\Handlers\HandleReactivateCollaboratorOpportunitiesBatch;
use Siren\Opportunities\Service\UpgradeRoutines\ReactivateCollaboratorOpportunities;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\WordPress\Integration\Opportunities\Listeners\RegisterCollaboratorReactivationStatus;
use Siren\WordPress\Integration\Opportunities\Listeners\ResumeCollaboratorReactivation;

/**
 * The job a WordPress site runs on its opportunities.
 *
 * Signing in now sets aside only a staff member's opportunity, so a job sets
 * back the ones the old rule set aside for a collaborator. The upgrade starts
 * it, a daily check starts it again while it is not done, and the Status &
 * Repair screen shows how it went. Siren Cloud cannot read a site's roles and
 * does not run it.
 */
final class Initializer implements HasUpdates, HasListeners, HasTaskHandlers
{
    /** @inheritDoc */
    public function getRoutines(): array
    {
        return [
            ReactivateCollaboratorOpportunities::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            Ready::class => ResumeCollaboratorReactivation::class,
            StatusReportRequested::class => RegisterCollaboratorReactivationStatus::class,
        ];
    }

    /** @inheritDoc */
    public function getTaskHandlers(): array
    {
        return [
            ReactivateCollaboratorOpportunitiesBatch::class => HandleReactivateCollaboratorOpportunitiesBatch::class,
        ];
    }
}
