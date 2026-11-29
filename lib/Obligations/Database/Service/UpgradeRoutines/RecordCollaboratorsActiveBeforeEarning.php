<?php

namespace Siren\Obligations\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Obligations\Core\Services\EarlierActiveCollaborators;

/**
 * Records, for the people on the site before Siren began keeping the facts,
 * who has been active and who is on their way in with no sign of it. See
 * {@see EarlierActiveCollaborators}.
 *
 * It runs once, as the site updates, before anyone joins under the new rule.
 * Running it again records nothing new. A failure is logged, and the people
 * it missed keep what they earn, since a person with neither fact counts as
 * having been active.
 *
 * Siren Cloud runs the same service for each organization on boot.
 * @see \Siren\SaaS\Database\RecordCollaboratorsActiveBeforeEarning
 */
class RecordCollaboratorsActiveBeforeEarning implements UpgradeRoutine
{
    public function __construct(
        protected EarlierActiveCollaborators $collaborators,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.274';
    }

    public function up(): void
    {
        try {
            $this->collaborators->record();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Siren could not record which collaborators were active before the update.');
        }
    }
}
