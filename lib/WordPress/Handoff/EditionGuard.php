<?php

namespace Siren\WordPress\Handoff;

/**
 * Keeps a Siren edition plugin, Lite or a paid edition, from running beside
 * the Siren Cloud connector.
 *
 * Two copies of Siren can't run in the same request: they share their code's
 * names. So an edition never runs while the connector is active. When the
 * connector is activated on a store that runs an edition, it records that
 * edition in the handoff record, the option {@see OPTION}, and the edition
 * stands down ({@see HANDED_OVER}) on every request after. The edition stays
 * installed, quietly, until the connector has moved the store to Siren Cloud
 * and deactivates it ({@see MOVED}).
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

    /** The edition stood down, and the connector runs the store. */
    public const HANDED_OVER = 'handed_over';

    /** The connector moved the store to Siren Cloud and deactivated the edition. */
    public const MOVED = 'moved';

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

        if ($record === null) {
            return true;
        }

        $edition = plugin_basename($pluginFile);

        // A completed move is permanent. The connector may be inactive after
        // cutover, but the store still runs its programs in Siren Cloud.
        if ($record['state'] === self::MOVED) {
            self::refuse($edition, $pluginName, true);

            return false;
        }

        if (!self::isActive($record['connector'])) {
            return true;
        }

        // It stood down when the connector was activated. It stays installed,
        // quietly, until the move deactivates it.
        if ($record['edition'] === $edition && $record['state'] === self::HANDED_OVER) {
            return false;
        }

        self::refuse($edition, $pluginName);

        return false;
    }

    /**
     * The handoff record, or null when no connector ever wrote one.
     *
     * @return array{connector: string, edition: string, tier: string, version: string|null, state: string, activatedAt: int|null}|null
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

        return [
            'connector' => $record['connector'],
            'edition' => is_string($record['edition'] ?? null) ? $record['edition'] : '',
            'tier' => is_string($record['tier'] ?? null) ? $record['tier'] : '',
            'version' => is_string($version) && $version !== '' ? $version : null,
            'state' => in_array($state, [self::HANDED_OVER, self::MOVED], true) ? $state : self::HANDED_OVER,
            'activatedAt' => $int('activatedAt'),
        ];
    }

    /**
     * Stores the handoff record.
     *
     * @param array{connector: string, edition: string, tier: string, version: string|null, state: string, activatedAt: int|null} $record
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
    public static function refuse(string $edition, string $pluginName, bool $moved = false): void
    {
        if (!function_exists('deactivate_plugins') && defined('ABSPATH')) {
            require_once constant('ABSPATH') . 'wp-admin/includes/plugin.php';
        }

        $network = is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[$edition]);
        deactivate_plugins($edition, true, $network);
        set_transient(self::REFUSAL_NOTICE, [
            'pluginName' => $pluginName,
            'moved' => $moved,
        ], DAY_IN_SECONDS);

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
    public static function refusalMessage(string $pluginName, bool $moved = false): string
    {
        if ($moved) {
            return sprintf(
                '%s was deactivated. This store has moved to Siren Cloud, so a Siren plugin can no longer run locally.',
                $pluginName
            );
        }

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
        $refusal = get_transient(self::REFUSAL_NOTICE);

        // Earlier versions stored only the name. Keep those pending notices
        // readable while carrying the reason for newly stored refusals.
        $pluginName = is_array($refusal) ? ($refusal['pluginName'] ?? null) : $refusal;
        $moved = is_array($refusal) && ($refusal['moved'] ?? false) === true;

        if (!is_string($pluginName) || $pluginName === '' || !current_user_can('activate_plugins')) {
            return;
        }

        delete_transient(self::REFUSAL_NOTICE);

        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(self::refusalMessage($pluginName, $moved)) . '</p></div>';
    }
}
