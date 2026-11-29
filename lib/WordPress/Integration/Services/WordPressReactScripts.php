<?php

namespace Siren\WordPress\Integration\Services;

/**
 * WordPress's own React scripts, which every Siren admin app script needs.
 *
 * The Vite builds for WordPress do not bundle React. They read
 * `window.React` and `window.ReactDOM`, which these WordPress handles define,
 * and make every element with `React.createElement` through a small JSX
 * runtime of their own (frontend/vite.config.ts, siren-wordpress-react).
 * Listing the handles as dependencies makes WordPress print them before any
 * Siren script tag. They are classic scripts and Siren's are modules, which
 * run only after the document is parsed, so the globals exist before the
 * first Siren module runs.
 *
 * WordPress registers both from 6.4, the plugin's minimum. Its
 * `react-jsx-runtime` script, registered only from 6.6, is not needed.
 */
final class WordPressReactScripts
{
    public const HANDLES = ['react', 'react-dom'];

    public const GUARD_HANDLE = 'siren-react-guard';

    /**
     * Registers the guard, a script that says why a Siren screen is empty when
     * WordPress's React is missing.
     *
     * A plugin that deregisters `react` makes WordPress drop every Siren
     * script, since they depend on it, and the screen would stay blank. The
     * guard has no dependencies, so WordPress still prints it. Once the page
     * has loaded, it checks for React and ReactDOM. When either is missing,
     * it puts the message in the container in place of the app and its
     * loading text, marks the container loaded so the portal's fade-in
     * shows it, and logs the same message to the console.
     *
     * @param string $containerId The id of the element the app mounts in.
     * @return string The guard's handle, to enqueue or print.
     */
    public static function registerGuard(string $containerId): string
    {
        $message = __("Siren couldn't load because WordPress's React script is missing on this page. Another plugin may have removed it.", 'siren-affiliates');
        $version = defined('SIREN_PLUGIN_VERSION') ? SIREN_PLUGIN_VERSION : null;

        wp_register_script(self::GUARD_HANDLE, false, [], $version, true);
        wp_add_inline_script(self::GUARD_HANDLE, implode("\n", [
            "window.addEventListener('load', function () {",
            "    if (window.React && window.ReactDOM) {",
            "        return;",
            "    }",
            "    var message = " . wp_json_encode($message) . ";",
            "    var container = document.getElementById(" . wp_json_encode($containerId) . ");",
            "    if (container) {",
            "        var notice = document.createElement('div');",
            "        notice.className = 'notice notice-error siren-react-missing';",
            "        notice.appendChild(document.createElement('p')).textContent = message;",
            "        container.replaceChildren(notice);",
            "        container.classList.add('loaded');",
            "    }",
            "    console.error(message);",
            "});",
        ]));

        return self::GUARD_HANDLE;
    }
}
