<?php

namespace Siren\WordPress\Configs;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\WordPress\Configs\Services\WordPressConfigValueProtector;
use Siren\WordPress\Configs\UpgradeRoutines\EncryptStoredPayoutCredentials;

/**
 * Settings on WordPress: the payout credentials are stored encrypted, with
 * keys kept in wp-config.php, and an upgrade encrypts the ones an older
 * release stored in plain text. Every other setting is stored as it is.
 */
final class Initializer implements HasClassDefinitions, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            WordPressConfigValueProtector::class => ConfigValueProtector::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            EncryptStoredPayoutCredentials::class,
        ];
    }
}
