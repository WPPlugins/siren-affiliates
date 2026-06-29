<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor;

/**
 * WordPress-side debug info: WP version, site URL, active theme, active
 * plugins, debug flags, permalink structure.
 *
 * Aims to mirror what Site Health's "Info" tab would show, pruned to what
 * matters for Siren triage.
 */
class WordPressUtilitiesContributor implements UtilitiesInfoContributor
{
    public function getKey(): string
    {
        return 'wordpress';
    }

    public function getLabel(): string
    {
        return 'WordPress';
    }

    /**
     * @return array<string, string|int|float|bool|null|array<mixed>>
     */
    public function getRows(): array
    {
        return [
            'wpVersion' => function_exists('get_bloginfo') ? (string) get_bloginfo('version') : 'unknown',
            'siteUrl' => function_exists('get_bloginfo') ? (string) get_bloginfo('url') : '',
            'homeUrl' => function_exists('home_url') ? (string) home_url() : '',
            'multisite' => function_exists('is_multisite') && is_multisite(),
            'locale' => function_exists('get_locale') ? (string) get_locale() : '',
            'timezone' => function_exists('wp_timezone_string') ? (string) wp_timezone_string() : '',
            'permalinkStructure' => function_exists('get_option') ? (string) get_option('permalink_structure', '') : '',
            'wpDebug' => defined('WP_DEBUG') && WP_DEBUG,
            'wpDebugLog' => defined('WP_DEBUG_LOG')
                ? (is_string(WP_DEBUG_LOG) ? WP_DEBUG_LOG : (bool) WP_DEBUG_LOG)
                : false,
            'scriptDebug' => defined('SCRIPT_DEBUG') && SCRIPT_DEBUG,
            'environmentType' => function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'unknown',
            'activeTheme' => $this->activeTheme(),
            'activePlugins' => $this->activePlugins(),
        ];
    }

    protected function activeTheme(): string
    {
        if (!function_exists('wp_get_theme')) {
            return '';
        }
        $theme = wp_get_theme();
        return $theme->get('Name') . ' ' . $theme->get('Version');
    }

    /**
     * @return list<string>
     */
    protected function activePlugins(): array
    {
        if (!function_exists('get_option')) {
            return [];
        }
        $active = get_option('active_plugins', []);
        if (!is_array($active)) {
            return [];
        }
        return array_values(array_map('strval', $active));
    }
}
