<?php
/**
 * Plugin Name: ReviewX – Multi-Criteria Product Reviews, Review Reminders & Google Reviews
 * Plugin URI:  https://reviewx.io
 * Description: Advanced Multi-Criteria Rating & Reviews for WooCommerce. Turn customer reviews into sales by leveraging reviews with multiple criteria, reminder emails, Google reviews, review schemas, and incentives like discounts.
 * Version:     3.0.1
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

// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
@ini_set('display_errors', 0);

defined('REVIEWX_VERSION') || define('REVIEWX_VERSION', '3.0.1');
defined('REVIEWX_DIR_PATH') || define('REVIEWX_DIR_PATH', plugin_dir_path(__FILE__));
defined('REVIEWX_DIR_NAME') || define('REVIEWX_DIR_NAME', basename(REVIEWX_DIR_PATH));
defined('REVIEWX_PREFIX') || define('REVIEWX_PREFIX', 'rvx_');
defined('REVIEWX_FILE') || define('REVIEWX_FILE', __FILE__);
defined('REVIEWX_URL') || define('REVIEWX_URL', plugins_url('/', __FILE__));
defined('REVIEWX_CUSTOMIZER_URL') || define('REVIEWX_CUSTOMIZER_URL', REVIEWX_URL . 'app/Customize/');
// Silence PHP deprecation warnings from third-party vendor packages & CLI tools across PHP 8.0 to 8.5+
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

// Only deprecations raised inside third-party packages are swallowed; everything else
// is handed straight back to WordPress.
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
        $file = str_replace('\\', '/', $errfile);
        if (
            strpos($file, '/vendor/') !== false ||
            strpos($file, 'wp-cli.phar') !== false ||
            strpos($file, 'Colors.php') !== false ||
            strpos($file, 'php-cli-tools') !== false
        ) {
            return true; // Suppress deprecation notices from third-party vendor libraries & CLI tools
        }
    }
    return false;
});

if (php_sapi_name() === 'cli') {
    return;
}

// Load Composer
require_once __DIR__ . '/vendor/autoload.php';

// Boot ReviewX
call_user_func(function ($bootstrap) {
    $bootstrap(__FILE__);
}, require(__DIR__ . '/bootstrap/boot.php'));
