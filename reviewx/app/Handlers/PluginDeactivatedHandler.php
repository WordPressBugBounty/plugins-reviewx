<?php

namespace ReviewX\Handlers;

use ReviewX\Api\AuthApi;
use ReviewX\WPDrill\Contracts\InvokableContract;
use Exception;
class PluginDeactivatedHandler implements InvokableContract
{
    public function __invoke() : void
    {
        global $wpdb;
        // RVX-NOTICES: stop the plan / billing-notice refreshes and drop the cached plan and notices
        \ReviewX\Utilities\Plan::forgetAll();
        // Stop the data sync: nothing would continue it, and its files hold customer data.
        \ReviewX\Sync\Bulk\Runner::abandon();
        \wp_clear_scheduled_hook(\ReviewX\Sync\Bulk\Ticker::HOOK);
        $rvxSites = \esc_sql($wpdb->prefix . 'rvx_sites');
        $cache_key = 'rvx_site_uid';
        $uid = \wp_cache_get($cache_key, 'reviewx');
        if (\false === $uid) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table read
            $uid = $wpdb->get_var('SELECT uid FROM `' . $rvxSites . '` ORDER BY id DESC LIMIT 1');
            if ($uid) {
                \wp_cache_set($cache_key, $uid, 'reviewx');
                // Cache indefinitely or with a default expiration
            }
        }
        if ($uid) {
            // Change rvx_sites table is_saas_sync to 0
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Local state modification
            $wpdb->update($rvxSites, ['is_saas_sync' => 0], ['uid' => $uid], ['%d'], ['%s']);
            // Mark sync flag locally
            \set_transient('rvx_reset_sync_flag', \true);
            try {
                // Attempt API call — skip gracefully on failure
                (new AuthApi())->changePluginStatus(['site_uid' => $uid, 'status' => 0, 'plugin_version' => \defined('REVIEWX_VERSION') ? REVIEWX_VERSION : 'unknown', 'wp_version' => \get_bloginfo('version')]);
            } catch (Exception $e) {
                // continue silently
            }
        }
        // Always clean up local data, regardless of API status
        (new \ReviewX\Services\CacheServices())->removeCache();
        (new \ReviewX\Services\Api\LoginService())->resetPostMeta();
        // Continue plugin deactivation
        return;
    }
}
