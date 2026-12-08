<?php

namespace ReviewX\Handlers\Upgrade;

\defined('ABSPATH') || exit;
use ReviewX\Services\DataSyncService;
use ReviewX\Sync\Bulk\Transport;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
/**
 * 3.0.3 (shipped in 3.1.0)
 *
 * 1. Removes order meta the old (API v1) order handlers wrote and nothing ever read:
 *    `_rvx_is_new_order` (post meta, written under one key and read under another),
 *    `_rvx_order_value` and `_rvx_order_item_value` (a copy of each status payload).
 *    Post meta and, on stores using High-Performance Order Storage, the orders meta table.
 * 2. One full sync, as 3.0.1 did: orders in custom statuses (shipped, delivered...) and
 *    failed orders were never synced, and the cloud keeps the old status of every order
 *    that moved into one. Only a re-sync corrects what it already holds.
 *
 * Safe to re-run: deleting absent meta does nothing and the sync keeps its own done flag.
 */
class Upgrade303
{
    public const DONE_OPTION = 'rvx_upgrade_303_resync';
    /** Old order meta keys, never read. */
    public const DEAD_ORDER_META = ['_rvx_is_new_order', '_rvx_order_value', '_rvx_order_item_value'];
    /** Seconds before the sync starts, so it does not run inside the request that updated the plugin. */
    private const DELAY = 60;
    public function run() : void
    {
        self::removeDeadOrderMeta();
        $this->resyncOnce();
    }
    public static function removeDeadOrderMeta() : void
    {
        global $wpdb;
        foreach (self::DEAD_ORDER_META as $key) {
            delete_post_meta_by_key($key);
        }
        if (Helper::tableExists('wc_orders_meta')) {
            foreach (self::DEAD_ORDER_META as $key) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time cleanup of WooCommerce's orders meta table, which has no meta API by key
                $wpdb->delete($wpdb->prefix . 'wc_orders_meta', ['meta_key' => $key], ['%s']);
            }
        }
    }
    private function resyncOnce() : void
    {
        if (\get_option(self::DONE_OPTION)) {
            return;
        }
        if (!Client::has() || !Client::getSync()) {
            // Not connected (or paused after a domain move): onboarding or the resync does the first sync.
            \update_option(self::DONE_OPTION, ['at' => \time(), 'scheduled' => \false, 'reason' => 'not_connected'], \false);
            return;
        }
        Transport::forgetProbe();
        $scheduled = (new DataSyncService())->scheduleInitialDataSync('upgrade', 'upgrade', self::DELAY);
        \update_option(self::DONE_OPTION, ['at' => \time(), 'scheduled' => (bool) $scheduled], \false);
    }
}
