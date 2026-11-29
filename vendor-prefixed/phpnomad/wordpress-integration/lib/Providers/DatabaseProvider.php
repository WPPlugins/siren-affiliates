<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Providers;

use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;

class DatabaseProvider implements HasGlobalDatabasePrefix, HasCollateProvider, HasCharsetProvider
{
    /** @inheritDoc */
    public function getGlobalDatabasePrefix(): string
    {
        global $wpdb;

        return $wpdb->prefix;
    }

    public function getCharset(): ?string
    {
        return 'utf8mb4';
    }

    public function getCollation(): ?string
    {
        return 'utf8mb4_unicode_ci';
    }
}
