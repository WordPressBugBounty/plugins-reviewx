<?php
/**
 * Plugin Name: ReviewX – Product Reviews for WooCommerce: Photo Reviews, Review Reminders & Multi-Criteria Ratings
 * Plugin URI:  https://reviewx.io
 * Description: WooCommerce product reviews with photo reviews, review reminder emails, discounts for reviews, multi-criteria ratings and Google rich snippets. Works on any post type.
 * Version:     3.3.2
 * Author:      ReviewX
 * Author URI:  https://reviewx.io
 * Text Domain: reviewx
 * Domain Path: /languages
 * @package     ReviewX
 * @author      ReviewX <support@reviewx.io>
 * @copyright   Copyright (C) 2024 ReviewX & JoulesLabs. All rights reserved.
 * License:      GPLv3 or later
 * License URI:  http://www.gnu.org/licenses/gpl-3.0.html
 * @since       1.0.0
 */

// don't call the file directly
defined('ABSPATH') || die();

if (defined('REVIEWX_BOOTSTRAPPED')) {
    return;
}

define('REVIEWX_BOOTSTRAPPED', true);

defined('REVIEWX_VERSION') || define('REVIEWX_VERSION', '3.3.2');
defined('REVIEWX_DIR_PATH') || define('REVIEWX_DIR_PATH', plugin_dir_path(__FILE__));
defined('REVIEWX_DIR_NAME') || define('REVIEWX_DIR_NAME', basename(REVIEWX_DIR_PATH));
defined('REVIEWX_PREFIX') || define('REVIEWX_PREFIX', 'rvx_');
defined('REVIEWX_FILE') || define('REVIEWX_FILE', __FILE__);
defined('REVIEWX_URL') || define('REVIEWX_URL', plugins_url('/', __FILE__));
defined('REVIEWX_CUSTOMIZER_URL') || define('REVIEWX_CUSTOMIZER_URL', REVIEWX_URL . 'app/Customize/');

// ReviewX reads and writes orders only through the WooCommerce CRUD API (wc_get_order,
// wc_get_orders, order meta), so it works with High-Performance Order Storage. Declared before
// the CLI bail-out below so `wp wc hpos` also sees it.
add_action('before_woocommerce_init', static function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
// The header name above is the WordPress.org name and has to match readme.txt. On the Plugins
// screen it would wrap over several lines in the narrow name column, so that list shows a
// short name instead.
add_filter('all_plugins', static function ($plugins) {
    $file = plugin_basename(__FILE__);
    if (is_array($plugins) && isset($plugins[$file]['Name'])) {
        $plugins[$file]['Name'] = 'ReviewX - Product Reviews';
    }

    return $plugins;
});
// Deprecation notices raised inside ReviewX's own bundled libraries (vendor/) are not
// actionable for site owners, so they are dropped. Every other error, from ReviewX or
// anything else, goes on to the handler that was there before (Query Monitor, a host's
// logger) or to PHP's own handling, so the site's error settings stay untouched.
$reviewxVendorDir = str_replace('\\', '/', __DIR__) . '/vendor/';
$reviewxPreviousErrorHandler = null;
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- chains to the previous handler; only filters this plugin's own vendor deprecations
$reviewxPreviousErrorHandler = set_error_handler(static function ($errno, $errstr, $errfile = '', $errline = 0) use (&$reviewxPreviousErrorHandler, $reviewxVendorDir) {
    if (($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED)
        && strpos(str_replace('\\', '/', (string) $errfile), $reviewxVendorDir) === 0) {
        return true;
    }
    if (is_callable($reviewxPreviousErrorHandler)) {
        return (bool) call_user_func($reviewxPreviousErrorHandler, $errno, $errstr, $errfile, $errline);
    }

    return false;
});

// Command line tools do without ReviewX, except cron: `wp cron event run` and a server cron job
// calling wp-cron.php take the plugin's events off the queue, so it has to be there to handle them.
if (php_sapi_name() === 'cli') {
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- compared with a fixed word only
    $reviewxCliArguments = isset($_SERVER['argv']) ? (array) $_SERVER['argv'] : [];
    if (!(defined('DOING_CRON') && DOING_CRON) && !(defined('WP_CLI') && WP_CLI && in_array('cron', $reviewxCliArguments, true))) {
        return;
    }
}

// Load Composer
require_once __DIR__ . '/vendor/autoload.php';

// Boot ReviewX
call_user_func(function ($bootstrap) {
    $bootstrap(__FILE__);
}, require(__DIR__ . '/bootstrap/boot.php'));
