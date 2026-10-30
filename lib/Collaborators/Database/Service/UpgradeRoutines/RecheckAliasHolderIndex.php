<?php

namespace Siren\Collaborators\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Database\Service\Services\AliasHolderIndexCheck;

/**
 * Runs the one-holder-per-code check again on a site that took
 * {@see AddAliasHolderIndex} while it had shared codes.
 *
 * That routine ran once, so a site whose codes were settled later never got
 * the index, and it counted a code a collaborator held in the past as
 * shared. This runs the check with the current-code rule, and leaves the
 * flag that keeps the admin screens running it until the index is in place.
 */
class RecheckAliasHolderIndex implements UpgradeRoutine
{
    public function __construct(protected AliasHolderIndexCheck $check)
    {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.264';
    }

    public function up(): void
    {
        $this->check->run();
    }
}
