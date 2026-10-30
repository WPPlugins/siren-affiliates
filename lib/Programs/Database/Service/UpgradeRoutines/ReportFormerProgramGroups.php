<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Programs\Database\Service\Services\FormerProgramGroups;
use Siren\Programs\Service\Listeners\AddFormerProgramGroupsNotice;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Tells a free plugin store which of its programs shared a program group.
 *
 * Lite 3.4.2 and earlier ran program groups, so only one program in a group
 * paid on a sale. Lite no longer ships groups, and every engaged program
 * pays. This keeps each former group of two or more programs for a notice
 * that names them. It changes no program: which ones should keep paying is
 * the store's call.
 *
 * Registered only where program groups do not ship.
 */
class ReportFormerProgramGroups implements UpgradeRoutine
{
    public function __construct(
        protected FormerProgramGroups $groups,
        protected UpgradeFindings $findings,
        protected LoggerStrategy $logger
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.264';
    }

    public function up(): void
    {
        try {
            foreach ($this->groups->withSeveralPrograms() as $group) {
                $this->findings->record(AddFormerProgramGroupsNotice::NOTICE, (string) $group['groupId'], $group);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
