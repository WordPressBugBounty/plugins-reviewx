<?php

defined( "ABSPATH" ) || exit;
use ReviewX\Utilities\Helper;
$reviewx_user_access_script = get_option('__user_setting_access') ?? '';

/**
 * Admin bundles are built by `frontend/vite.admin.config.ts` into
 * frontend/dist/admin. Each page gets one ES-module entry; Vue, Headless UI,
 * share-ui etc. live in hashed shared chunks the entry imports itself, so
 * only the entry is registered here. `pages` restricts loading to the
 * ReviewX screens that mount that app — previously every bundle loaded on
 * every wp-admin page.
 */
// Which admin screen is open decides which bundle is enqueued. Read-only, and it runs
// on every admin page load, so there is no form and no nonce to verify.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$reviewx_admin_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
$reviewx_is_reviewx_page = $reviewx_admin_page === 'reviewx' || strpos($reviewx_admin_page, 'reviewx_') === 0;

$reviewx_admin_app = static function (string $handle, string $file, array $pages): array {
    $path = dirname(__DIR__) . '/frontend/dist/admin/apps/' . $file;
    return [
        'handle' => $handle,
        'src' => 'frontend/dist/admin/apps/' . $file,
        'deps' => ['rvx_user_access_script'],
        'ver' => file_exists($path) ? (string) filemtime($path) : false,
        'in_footer' => true,
        'attributes' => ['type' => 'module'],
        'pages' => $pages,
    ];
};

$reviewx_admin_scripts = [
    [
        'handle' => 'rvx_user_access_script',
        'src' => 'resources/js/rvx_user_access_script.js',
        'deps' => [],
        'ver' => false,
        'in_footer' => true,
        'pages' => ['*'],
    ],
    $reviewx_admin_app('reviewx-admin-onBoarding-js', 'onBoarding/rvx-on-boarding.js', ['reviewx']),
    $reviewx_admin_app('reviewx-admin-dashboard-js', 'dashboard/rvx-dashboard.js', ['reviewx']),
    $reviewx_admin_app('reviewx-admin-reviews-js', 'reviews/rvx-reviews.js', ['reviewx_reviews']),
    $reviewx_admin_app('reviewx-admin-questions-js', 'questions/rvx-questions.js', ['reviewx_questions']),
    $reviewx_admin_app('reviewx-admin-reviewReminder-js', 'reviewReminder/rvx-review-reminder.js', ['reviewx_review_reminder']),
    $reviewx_admin_app('reviewx-admin-reviewDiscount-js', 'reviewDiscount/rvx-review-discount.js', ['reviewx_discount_for_review']),
    $reviewx_admin_app('reviewx-admin-generalSettings-js', 'generalSettings/rvx-general-settings.js', ['reviewx_settings']),
    $reviewx_admin_app('reviewx-admin-customPost-js', 'customPost/rvx-custom-post.js', ['reviewx_cpt_review']),
    $reviewx_admin_app('reviewx-admin-integration-js', 'integration/rvx-integration.js', ['reviewx_google_review']),
    $reviewx_admin_app('reviewx-admin-review-import-export-js', 'importExport/rvx-review-import-export.js', ['reviewx_import_export']),
    $reviewx_admin_app('reviewx-admin-tools-js', 'tools/rvx-tools.js', ['reviewx_tools']),
    $reviewx_admin_app('reviewx-admin-shortcodes-js', 'shortcodes/rvx-shortcodes.js', ['reviewx_shortcodes']),
];

$reviewx_admin_css_file = dirname(__DIR__) . '/frontend/dist/admin/shared/rvx-admin.css';
$reviewx_admin_styles = [
    [
        'handle' => 'reviewx-admin-css',
        'src' => 'frontend/dist/admin/shared/rvx-admin.css',
        'deps' => [],
        'ver' => file_exists($reviewx_admin_css_file) ? (string) filemtime($reviewx_admin_css_file) : false,
        'media' => 'all',
        'in_footer' => false,
        'pages' => ['*reviewx*'],
    ],
];

$reviewx_for_current_page = static function (array $assets) use ($reviewx_admin_page, $reviewx_is_reviewx_page): array {
    return array_values(array_filter($assets, static function (array $asset) use ($reviewx_admin_page, $reviewx_is_reviewx_page) {
        $pages = $asset['pages'] ?? ['*reviewx*'];
        if (in_array('*', $pages, true)) {
            return true;
        }
        if (in_array('*reviewx*', $pages, true)) {
            return $reviewx_is_reviewx_page;
        }
        return in_array($reviewx_admin_page, $pages, true);
    }));
};

$reviewx_config = [
    'admin' => [
        'scripts' => $reviewx_for_current_page($reviewx_admin_scripts),

       'localize_scripts' => [
       ['handle' => 'rvx_user_access_script', 'objectName' => 'rvxUserAccess', 'data' => [
           'rvx_user_settings_access' => json_decode($reviewx_user_access_script),
       ]],
    ],

        'styles' => $reviewx_for_current_page($reviewx_admin_styles),
    ],
    'frontend' => [
        'scripts' => [
            [
                'handle' => 'reviewx-helper',
                'src' => 'resources/js/helper.js',
                'deps' => [],
                'ver' => false,
                'in_footer' => true,
                'attributes' => []
            ],
            [
                'handle' => 'reviewx-storefront',
                'src' => 'resources/js/reviewx-storefront.js',
                'deps' => ['reviewx-helper'],
                'ver' => false,
                'in_footer' => true,
                'attributes' => [],
            ],
            [
                'handle' => 'alpine-js',
                'src' => 'resources/js/alpine.js',
                'deps' => [
                    'reviewx-helper',
                    'reviewx-storefront',
                ],
                'ver' => false,
                'in_footer' => true,
                'attributes' => [
                    'defer' => true,
                ],
            ],
        ],
    //    'localize_scripts' => [['handle' => 'reviewx-storeFront-js', 'objectName' => 'rvx_locals', 'data' => [
    //        'rvx_user_settings_access' => json_decode($reviewx_user_access_script),
    //    ]]],
        'styles' => [
            [
                'handle' => 'reviewx-store-front-font-css',
                'src' => 'resources/assets/font.css',
                'deps' => [],
                'ver' => false,
                'media' => 'all',
                'in_footer' => false
            ],
            [
                'handle' => 'reviewx-store-front-css',
                'src' => 'resources/assets/widget.css',
                'deps' => [],
                'ver' => false,
                'media' => 'all',
                'in_footer' => false
            ]
        ]
    ],
];

/**
 * Cache-bust every enqueued asset by its file mtime so rebuilt bundles (ES
 * modules especially) are re-fetched instead of served stale from browser cache.
 * `ver => false` only stamps the unchanging WP core version, which left updated
 * app bundles cached under an identical URL. Falls back to plugin version.
 */
$reviewx_asset_ver = static function (string $src) {
    $path = REVIEWX_DIR_PATH . $src;
    return file_exists($path) ? filemtime($path) : REVIEWX_VERSION;
};

foreach (['admin', 'frontend'] as $reviewx_ctx) {
    foreach (['scripts', 'styles'] as $reviewx_type) {
        if (empty($reviewx_config[$reviewx_ctx][$reviewx_type])) {
            continue;
        }
        foreach ($reviewx_config[$reviewx_ctx][$reviewx_type] as &$reviewx_asset) {
            if (isset($reviewx_asset['src'])) {
                $reviewx_asset['ver'] = $reviewx_asset_ver($reviewx_asset['src']);
            }
        }
        unset($reviewx_asset);
    }
}

return $reviewx_config;
