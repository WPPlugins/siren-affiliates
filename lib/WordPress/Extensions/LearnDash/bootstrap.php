<?php
defined('ABSPATH') || exit;

/*
 *
 * Description: Integrates LearnDash with Siren Affiliates.
 * Author: Novatorius, LLC
 * Author URI: https://sirenaffiliates.com
 * Version: 1.0.0
 * Requires PHP: 8.1
 */

use Siren\Extensions\Core\Facades\Extensions;
use Siren\WordPress\Extensions\LearnDash\Integration;

const SIREN_LEARNDASH_ROOT = __FILE__;

if (function_exists('add_action')) {
    add_action('siren_ready', function () {
        Extensions::add(Integration::getId(), fn() => new Integration());
    }, 0);
}
