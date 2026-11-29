<?php
defined('ABSPATH') || exit;
/*
 * Plugin Name: Siren Affiliates - Affiliate & Partner Program Manager for WooCommerce
 * Description: Design and run custom affiliate programs, referral systems, and partner incentives for WooCommerce. No coding required.
 * Author: Novatorius, LLC
 * Author URI: https://sirenaffiliates.com
 * Version: 3.6.270
 * Requires PHP: 8.2
 * Requires at least: 6.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: siren-affiliates
 * Domain Path: /languages
 */

use Siren\Application\Application as Application;
use Siren\LiteApplication\Composition as BuildComposition;
use Siren\LiteApplication\Initializer as LiteInitializer;
use Siren\WordPress\Integration\ScheduleMembershipTimeLimitsInitializer as ScheduleMembershipTimeLimitsInitializer;

// An edition never runs beside the Siren Cloud connector. The edition the
// connector moves the store from stands down as the connector is activated.
// Any other deactivates itself and says why.
if (!class_exists(\Siren\WordPress\Handoff\EditionGuard::class, false)) {
    require_once __DIR__ . '/lib/WordPress/Handoff/EditionGuard.php';
}
if (!\Siren\WordPress\Handoff\EditionGuard::admits(__FILE__, 'Siren Affiliates')) {
    return;
}

// Prevent running if another Siren tier is already active
if (defined('SIREN_TIER_ACTIVE')) {
    add_action('admin_notices', function() {
        echo wp_kses_post('<div class="notice notice-error is-dismissible"><p><strong>Siren Conflict:</strong> Multiple Siren tier plugins are active. Please deactivate all but one.</p></div>');
    });
    return;
}
define('SIREN_TIER_ACTIVE', 'lite');
define('SIREN_PLUGIN_VERSION', '3.6.270');
define('SIREN_BEACON_URL', 'https://beacon.sirenaffiliates.com/beacon/v1');

// Carries the entry-file path so plugin_basename() can derive the exact key
// WordPress uses in active_plugins and the update_plugins transient.
if (!defined('SIREN_PLUGIN_FILE')) {
    define('SIREN_PLUGIN_FILE', __FILE__);
}

// Load autoloader
require_once __DIR__ . '/vendor/autoload.php';

// Load scoped vendor autoloader (Strauss namespace-prefixed packages)
if (file_exists(__DIR__ . '/vendor-prefixed/autoload.php')) {
    require_once __DIR__ . '/vendor-prefixed/autoload.php';
}

// Define tier root path for module system
define('SIREN_LITE_WORDPRESS_APPLICATION_ROOT', __DIR__ . '/lib/LiteApplication/module.php');

// Define frontend assets path (self-contained in distribution)
define('SIREN_FRONTEND_DIST_PATH', __DIR__ . '/frontend');

/**
 * Registers the installation process, which runs when the plugin activates.
 */
register_activation_hook(__FILE__, function () {
	(new Application(new BuildComposition()))->install();
});

/**
 * Bootstrap the plugin.
 */
(new Application(new BuildComposition()))->init(
	new LiteInitializer(),
	new ScheduleMembershipTimeLimitsInitializer()
);
