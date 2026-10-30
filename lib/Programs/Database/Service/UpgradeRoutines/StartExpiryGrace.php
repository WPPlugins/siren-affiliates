<?php

namespace Siren\Programs\Database\Service\UpgradeRoutines;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Programs\Service\Services\ExpiryGrace;

/**
 * Gives each program's engagement expiry one window from the moment the site
 * updates, before it ends any engagement. See {@see ExpiryGrace}.
 *
 * Siren Cloud does the same on the first boot after the deploy, from
 * {@see \Siren\SaaS\Programs\StartExpiryGracePerOrg}.
 */
class StartExpiryGrace implements UpgradeRoutine
{
    public function __construct(
        protected ExpiryGrace $grace,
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
            $this->grace->start(new DateTime());
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
