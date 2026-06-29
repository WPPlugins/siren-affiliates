<?php
defined('ABSPATH') || exit;

/**
 * WordPress Core Extension
 *
 * This extension is automatically loaded by the main Siren plugin when running
 * in WordPress. It declares support for core WordPress features like Posts.
 */

use Siren\Extensions\Core\Facades\Extensions;
use Siren\WordPress\Extensions\Core\Integration;

if ( ! function_exists( 'add_action' ) ) {
    return;
}

add_action('siren_ready', function(){
    Extensions::add(Integration::getId(), function() {
        $integration = new Integration();
        $integration->load();
        return $integration;
    });
}, 0);
