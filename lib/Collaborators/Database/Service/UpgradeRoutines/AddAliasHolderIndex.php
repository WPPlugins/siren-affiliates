<?php

namespace Siren\Collaborators\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Collaborators\Database\Service\Services\AliasHolderIndexCheck;

/**
 * Adds the one-holder-per-code index to an aliases table that predates it.
 *
 * A new install gets the index from CREATE TABLE. An existing table may hold
 * duplicates, so {@see AliasHolderIndexCheck} checks first, and leaves the
 * index off while a code is held by two collaborators. The application
 * refuses new duplicates either way.
 */
class AddAliasHolderIndex implements UpgradeRoutine
{
    public function __construct(protected AliasHolderIndexCheck $check)
    {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.21';
    }

    public function up(): void
    {
        $this->check->run();
    }
}
