<?php

namespace ReviewX\Rest\Controllers;

use ReviewX\Services\CacheServices;
use WP_REST_Request;
use WP_REST_Response;
use ReviewX\Utilities\Helper;
class CacheController
{
    protected CacheServices $cacheService;
    public function __construct()
    {
        $this->cacheService = new CacheServices();
    }
    public function clearAdminCache(WP_REST_Request $request) : WP_REST_Response
    {
        $this->cacheService->removeCache();
        return Helper::rest(['success' => \true])->success('Admin API cache cleared successfully.');
    }
    public function clearProductCache(WP_REST_Request $request) : WP_REST_Response
    {
        $productId = $request->get_param('product_id');
        if ($productId === 'all') {
            global $wpdb;
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rvx_%_latest_reviews%'");
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_rvx_%_latest_reviews%'");
            return Helper::rest(['success' => \true])->success('All product caches cleared.');
        }
        if ($productId) {
            $this->cacheService->removeProductCache($productId);
            return Helper::rest(['success' => \true])->success('Product cache cleared.');
        }
        return Helper::rest(['success' => \false])->fails('Product ID is required.');
    }
    public function clearShortcodeCache(WP_REST_Request $request) : WP_REST_Response
    {
        $type = $request->get_param('type');
        if ($type === 'all') {
            \delete_transient('rvx_review_shortcode');
            \delete_transient('rvx_shortcode_transient');
            \delete_transient('rvx_shortcode_all_reviews');
            global $wpdb;
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rvx_google_reviews_cache_%'");
            $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_rvx_google_reviews_cache_%'");
            return Helper::rest(['success' => \true])->success('All shortcode caches cleared.');
        }
        if ($type) {
            if ($type === 'google_review_list') {
                global $wpdb;
                $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_rvx_google_reviews_cache_%'");
                $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_rvx_google_reviews_cache_%'");
            } else {
                \delete_transient('rvx_review_shortcode');
                \delete_transient('rvx_shortcode_transient');
                \delete_transient('rvx_shortcode_all_reviews');
            }
            return Helper::rest(['success' => \true])->success('Specific shortcode cache cleared.');
        }
        return Helper::rest(['success' => \false])->fails('Type is required.');
    }
}
