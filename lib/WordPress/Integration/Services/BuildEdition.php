<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Engagements\Core\Interfaces\InstalledEdition;

/**
 * The edition `bin/build.php` wrote into this plugin's entry file.
 */
final class BuildEdition implements InstalledEdition
{
    public function slug(): string
    {
        return defined('SIREN_TIER_ACTIVE') ? (string) \SIREN_TIER_ACTIVE : self::LITE;
    }
}
