<?php

namespace Siren\WordPress\Handoff;

/**
 * Keeps a Siren edition plugin, Lite or a paid edition, from running beside
 * the Siren Cloud connector.
 *
 * Two copies of Siren can't run in the same request: they share their code's
 * names. So an edition never runs while the connector is active, apart from
 * one case. When the connector is activated on a store that runs an edition,
 * it records that edition in the handoff record, the option
 * {@see OPTION}, and waits. The edition keeps running until the engine work
 * it queued has finished ({@see FINISHING}), then hands the store over
 * ({@see HANDED_OVER}) and stands down on every request after. The connector
 * then moves the store to Siren Cloud, and deactivates the edition at the
 * end ({@see MOVED}).
 *
 * Any other edition that runs while the connector is active, before or after
 * the move, deactivates itself and says why. So does the moved edition if
 * someone activates it again.
 *
 * Each edition's plugin entry file loads this class by its path, before its
 * autoloader, and asks {@see admits()} before it boots. It uses WordPress
 * functions only, and names nothing from the connector, so an edition carries
 * no connector code. The connector ships the same file, and whichever plugin
 * loads first defines the class.
 */
final class EditionGuard
{
    /** The option that holds the handoff record. The connector writes it. */
    public const OPTION = 'siren_cloud_connector_handoff';

    /** The edition runs until it has finished its queued engine work. */
    public const FINISHING = 'finishing';

    /** The edition stood down, and the connector runs the store. */
    public const HANDED_OVER = 'handed_over';

    /** The connector moved the store to Siren Cloud and deactivated the edition. */
    public const MOVED = 'moved';

    /**
     * How long an edition's queue must stay empty, across two looks, before
     * it hands the store over. Longer than a request can run, so a request
     * that booted as the edition and could still queue work has ended.
     */
    public const QUIET_SECONDS = 120;

    /**
     * The option that holds when a request that ran as the edition last
     * ended, while a connector waits on it. Kept apart from the handoff
     * record and not autoloaded, since every such request writes it.
     */
    public const ACTIVITY_OPTION = 'siren_cloud_connector_edition_activity';

    /** The transient that carries a refusal to the next admin screen. */
    public const REFUSAL_NOTICE = 'siren_edition_refused';

    /**
     * Whether the edition whose entry file this is may boot on this request.
     * An edition the connector doesn't admit deactivates itself and says why.
     *
     * @param string $pluginFile The edition's entry file, `__FILE__` there.
     * @param string $pluginName The edition's name, for the notice.
     */
    public static function admits(string $pluginFile, string $pluginName): bool
    {
        $record = self::record();

        if ($record === null || !self::isActive($record['connector'])) {
            return true;
        }

        $edition = plugin_basename($pluginFile);

        if ($record['edition'] === $edition && $record['state'] === self::FINISHING) {
            return true;
        }

        // It handed the store over. It stays installed, quietly, until the
        // move deactivates it.
        if ($record['edition'] === $edition && $record['state'] === self::HANDED_OVER) {
            return false;
        }

        self::refuse($edition, $pluginName);

        return false;
    }

    /**
     * The handoff record, or null when no connector ever wrote one.
     *
     * @return array{connector: string, edition: string, tier: string, version: string|null, state: string, handedOverAt: int|null, activatedAt: int|null, connectorVersion: string|null, quietSince: int|null}|null
     */
    public static function record(): ?array
    {
        $record = get_option(self::OPTION);

        if (!is_array($record) || !is_string($record['connector'] ?? null) || $record['connector'] === '') {
            return null;
        }

        $state = $record['state'] ?? null;
        $version = $record['version'] ?? null;
        $int = fn(string $key): ?int => is_int($record[$key] ?? null) ? $record[$key] : null;
        $connectorVersion = $record['connectorVersion'] ?? null;

        return [
            'connector' => $record['connector'],
            'edition' => is_string($record['edition'] ?? null) ? $record['edition'] : '',
            'tier' => is_string($record['tier'] ?? null) ? $record['tier'] : '',
            'version' => is_string($version) && $version !== '' ? $version : null,
            'state' => in_array($state, [self::FINISHING, self::HANDED_OVER, self::MOVED], true) ? $state : self::FINISHING,
            'handedOverAt' => $int('handedOverAt'),
            'activatedAt' => $int('activatedAt'),
            'connectorVersion' => is_string($connectorVersion) && $connectorVersion !== '' ? $connectorVersion : null,
            'quietSince' => $int('quietSince'),
        ];
    }

    /**
     * Notes that a request that ran as the edition ended at this time. An
     * earlier time never replaces a later one.
     */
    public static function stampActivity(int $at): void
    {
        if ($at > (self::lastActivityAt() ?? 0)) {
            update_option(self::ACTIVITY_OPTION, $at, false);
        }
    }

    /**
     * When a request that ran as the edition last ended, while a connector
     * waited on it, or null.
     */
    public static function lastActivityAt(): ?int
    {
        $at = get_option(self::ACTIVITY_OPTION);

        return is_numeric($at) ? (int) $at : null;
    }

    /**
     * Stores the handoff record.
     *
     * @param array{connector: string, edition: string, tier: string, version: string|null, state: string, handedOverAt: int|null, activatedAt: int|null, connectorVersion: string|null, quietSince: int|null} $record
     */
    public static function save(array $record): void
    {
        update_option(self::OPTION, $record, true);
    }

    /**
     * Whether a plugin is active on this site, or across the network, and
     * its files are still there. A plugin deleted from disk stays listed as
     * active until WordPress next checks.
     */
    public static function isActive(string $plugin): bool
    {
        if ($plugin === '') {
            return false;
        }

        if (defined('WP_PLUGIN_DIR') && !file_exists(constant('WP_PLUGIN_DIR') . '/' . $plugin)) {
            return false;
        }

        if (in_array($plugin, (array) get_option('active_plugins', []), true)) {
            return true;
        }

        if (!is_multisite()) {
            return false;
        }

        return isset(((array) get_site_option('active_sitewide_plugins', []))[$plugin]);
    }

    /**
     * Deactivates an edition the connector doesn't admit, and leaves word for
     * the admin.
     */
    public static function refuse(string $edition, string $pluginName): void
    {
        if (!function_exists('deactivate_plugins') && defined('ABSPATH')) {
            require_once constant('ABSPATH') . 'wp-admin/includes/plugin.php';
        }

        $network = is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[$edition]);
        deactivate_plugins($edition, true, $network);
        set_transient(self::REFUSAL_NOTICE, $pluginName, DAY_IN_SECONDS);

        // WordPress would say the plugin was activated. It was not.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        unset($_GET['activate']);

        if (!has_action('admin_notices', [self::class, 'showRefusal'])) {
            add_action('admin_notices', [self::class, 'showRefusal']);
        }
    }

    /**
     * What the admin reads after an edition deactivated itself.
     */
    public static function refusalMessage(string $pluginName): string
    {
        return sprintf(
            '%s was deactivated. This store runs on Siren Cloud through the Siren Cloud Connector, and a Siren plugin can\'t run beside it. Siren\'s Connection settings show the store\'s connection to Siren Cloud.',
            $pluginName
        );
    }

    /**
     * Shows a refusal that waits, once, to an admin who manages plugins.
     */
    public static function showRefusal(): void
    {
        $pluginName = get_transient(self::REFUSAL_NOTICE);

        if (!is_string($pluginName) || $pluginName === '' || !current_user_can('activate_plugins')) {
            return;
        }

        delete_transient(self::REFUSAL_NOTICE);

        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(self::refusalMessage($pluginName)) . '</p></div>';
    }
}
