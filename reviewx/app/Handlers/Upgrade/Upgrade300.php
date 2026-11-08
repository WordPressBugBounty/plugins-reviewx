<?php

namespace ReviewX\Handlers\Upgrade;

\defined('ABSPATH') || exit;
/**
 * 3.0.0
 *
 * - Storefront review caches written by 2.x were wp_slash()'d before being
 *   stored, so the cached branch served backslashes. Drop every storefront
 *   transient once; they rebuild on the next request unslashed.
 */
class Upgrade300
{
    public function run() : void
    {
        $this->purgeStorefrontTransients();
    }
    private function purgeStorefrontTransients() : void
    {
        global $wpdb;
        // Options table: covers sites without a persistent object cache.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off upgrade purge
        $wpdb->query("DELETE FROM {$wpdb->options}\n             WHERE option_name LIKE '\\_transient\\_rvx\\_%\\_reviews'\n                OR option_name LIKE '\\_transient\\_timeout\\_rvx\\_%\\_reviews'\n                OR option_name LIKE '\\_transient\\_rvx\\_%\\_latest\\_reviews\\_insight'\n                OR option_name LIKE '\\_transient\\_timeout\\_rvx\\_%\\_latest\\_reviews\\_insight'\n                OR option_name IN ('_transient_rvx_shortcode_transient', '_transient_timeout_rvx_shortcode_transient',\n                                   '_transient_rvx_shortcode_all_reviews', '_transient_timeout_rvx_shortcode_all_reviews')");
        // Persistent object cache (Redis/Memcached): transients never touch the
        // options table there. Flush the transient group where the drop-in supports
        // it; otherwise fall back to a full flush once — the only way to be sure the
        // slashed entries are gone.
        if (\wp_using_ext_object_cache()) {
            if (\function_exists('wp_cache_supports') && \wp_cache_supports('flush_group')) {
                \wp_cache_flush_group('transient');
                \wp_cache_flush_group('site-transient');
            } else {
                \wp_cache_flush();
            }
        }
    }
}
