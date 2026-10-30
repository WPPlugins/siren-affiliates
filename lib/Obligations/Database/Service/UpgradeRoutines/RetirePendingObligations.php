<?php

namespace Siren\Obligations\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Obligations\Core\Services\PendingObligationRetirement;

/**
 * Moves the obligations that hold the retired `pending` status to `approved`,
 * the one status fulfillment generation pays, and the ones a payout holds to
 * `complete`. See {@see PendingObligationRetirement}.
 *
 * Running it again changes nothing. A new install never held the status.
 *
 * Siren Cloud runs the same service for each organization on boot.
 * @see \Siren\SaaS\Database\RetirePendingObligations
 */
class RetirePendingObligations implements UpgradeRoutine
{
    public function __construct(
        protected PendingObligationRetirement $retirement
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        $this->retirement->run();
    }
}
