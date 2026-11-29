<?php

namespace Siren\Opportunities\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Opportunities\Service\Services\CollaboratorReactivation;
use Throwable;

/**
 * Starts the job that sets back to `active` each opportunity the old sign-in
 * rule set `invalid` for an account that is not staff now
 * ({@see CollaboratorReactivation}). The job runs in later requests, a batch
 * at a time, and keeps its own done marker, so nothing here depends on
 * finishing in this request.
 *
 * The update service needs a version. This is the first one after the last
 * release, 3.6.269, so any upgrade to the release that ships it runs it. A
 * daily check starts the job too while its marker is unset, so a site that
 * skips this step still gets it.
 */
class ReactivateCollaboratorOpportunities implements UpgradeRoutine
{
    public function __construct(
        protected CollaboratorReactivation $reactivation,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.270';
    }

    public function up(): void
    {
        try {
            $this->reactivation->queue();
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not start setting back the opportunities that signing in as a collaborator had set aside. A daily check starts it later.', ['error' => get_class($e)]);
        }
    }
}
