<?php

namespace ReviewX\Rest\Controllers;

use ReviewX\Cache\Store;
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
    /**
     * Everything at once: plugin caches (all groups, admin transients) plus a purge
     * request to every page cache / CDN detected on the site. Returns what was found
     * so the merchant can see the purge actually reached their cache layer.
     */
    public function clearAllCache(WP_REST_Request $request) : WP_REST_Response
    {
        Store::flushAll();
        $this->cacheService->removeCache();
        \ReviewX\Cache\Purger::all();
        return Helper::rest(['success' => \true, 'detected' => \ReviewX\Cache\Purger::detected()])->success('All ReviewX caches cleared and page caches purged.');
    }
    /** Cache layers detected on this site (page caches, CDN, object cache) for Tools → Cache. */
    public function diagnostics(WP_REST_Request $request) : WP_REST_Response
    {
        return Helper::rest(['detected' => \ReviewX\Cache\Purger::detected(), 'object_cache' => \wp_using_ext_object_cache(), 'versions' => ['storefront' => Store::version(Store::STOREFRONT), 'sitewide' => Store::version(Store::SITEWIDE)]])->success('Success');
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
            // Version bump: also covers persistent object caches, where an options-table
            // DELETE never reaches the cached transients.
            Store::flush(Store::STOREFRONT);
            Store::flush(Store::SITEWIDE);
            \ReviewX\Cache\Purger::all();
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
            Store::flush(Store::SITEWIDE);
            Store::flush(Store::GOOGLE);
            return Helper::rest(['success' => \true])->success('All shortcode caches cleared.');
        }
        if ($type) {
            if ($type === 'google_review_list') {
                Store::flush(Store::GOOGLE);
                // per-place keys are not enumerable
            } else {
                Store::forget('review_shortcode', Store::SITEWIDE);
                Store::forget('shortcode_transient', Store::SITEWIDE);
                Store::forget('shortcode_all_reviews', Store::SITEWIDE);
            }
            return Helper::rest(['success' => \true])->success('Specific shortcode cache cleared.');
        }
        return Helper::rest(['success' => \false])->fails('Type is required.');
    }
}
