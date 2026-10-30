<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Programs\Service\Services\LeadConversionRepair;

/**
 * Lets each Fixed per Lead program that credits sales only credit leads,
 * and keeps it for a notice. See {@see LeadConversionRepair}.
 *
 * Siren Cloud runs the same repair from
 * {@see \Siren\SaaS\Programs\RepairLeadConversionTypesPerOrg}.
 */
class RepairLeadConversionTypes implements UpgradeRoutine
{
    public function __construct(
        protected LeadConversionRepair $repair,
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
            $repaired = $this->repair->repair();

            if ($repaired !== []) {
                $this->logger->info('Fixed per Lead programs now credit leads: ' . implode(', ', $repaired) . '.');
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
