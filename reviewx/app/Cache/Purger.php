<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * Page-cache / CDN purge fan-out.
 *
 * ReviewX renders review data client-side, but the surrounding HTML still
 * carries state that changes with reviews and settings: the theme's own star
 * rating in product templates, the widget config snapshot, shortcode pages.
 * Nothing purged those before, so a merchant on WP Rocket / LiteSpeed /
 * Cloudflare saw stale ratings and settings until the cache expired. Every
 * known cache plugin and host is called through its public API when present;
 * unknown ones can hook `reviewx_purge_post` / `reviewx_purge_all`.
 *
 * Every call is wrapped so a misbehaving cache plugin can never break the
 * review that triggered it.
 *
 * The hook names below belong to those plugins, so they cannot carry our prefix.
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
 */
final class Purger
{
    /** Purge the cached HTML of one post/product (and its permalink on CDNs). */
    public static function post(int $postId) : void
    {
        if ($postId <= 0) {
            return;
        }
        $url = \get_permalink($postId) ?: '';
        self::safely(static function () use($postId, $url) {
            \clean_post_cache($postId);
            // WP Rocket
            if (\function_exists('ReviewX\\rocket_clean_post')) {
                rocket_clean_post($postId);
            }
            // LiteSpeed Cache
            \do_action('litespeed_purge_post', $postId);
            // W3 Total Cache
            if (\function_exists('ReviewX\\w3tc_flush_post')) {
                w3tc_flush_post($postId);
            }
            // WP Super Cache
            if (\function_exists('wp_cache_post_change')) {
                \wp_cache_post_change($postId);
            }
            // WP Fastest Cache
            if (isset($GLOBALS['wp_fastest_cache']) && \method_exists($GLOBALS['wp_fastest_cache'], 'singleDeleteCache')) {
                $GLOBALS['wp_fastest_cache']->singleDeleteCache(\false, $postId);
            }
            // SiteGround Optimizer
            if ($url && \function_exists('ReviewX\\sg_cachepress_purge_cache')) {
                sg_cachepress_purge_cache($url);
            }
            // Cache Enabler
            \do_action('cache_enabler_clear_page_cache_by_post_id', $postId);
            // Hummingbird
            \do_action('wphb_clear_page_cache', $postId);
            // Swift / Comet Cache
            if (\class_exists('ReviewX\\comet_cache') && \method_exists('\\comet_cache', 'clearPost')) {
                \ReviewX\comet_cache::clearPost($postId);
            }
            // Cloudflare plugin (URL purge)
            if ($url) {
                \do_action('cloudflare_purge_by_url', [$url]);
            }
            // Nginx helper / Flywheel
            if ($url) {
                \do_action('rt_nginx_helper_purge_url', $url);
            }
            // Varnish HTTP Purge
            if ($url) {
                \do_action('vhp_purge_url', $url);
            }
            // Pantheon
            if (\function_exists('ReviewX\\pantheon_wp_clear_edge_paths') && $url) {
                pantheon_wp_clear_edge_paths([\wp_parse_url($url, \PHP_URL_PATH) ?: '/']);
            }
            // Kinsta
            if (isset($GLOBALS['kinsta_cache']) && $url && !empty($GLOBALS['kinsta_cache']->kinsta_cache_purge) && \method_exists($GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_complete_url')) {
                $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_url($url);
            }
            // WP Engine
            if (\class_exists('ReviewX\\WpeCommon') && \method_exists('\\WpeCommon', 'purge_varnish_cache')) {
                \ReviewX\WpeCommon::purge_varnish_cache($postId);
            }
            \do_action('reviewx_purge_post', $postId, $url);
        });
    }
    /** Purge everything. Used when a setting that shapes every page changes. */
    public static function all() : void
    {
        self::safely(static function () {
            // WP Rocket
            if (\function_exists('ReviewX\\rocket_clean_domain')) {
                rocket_clean_domain();
            }
            // LiteSpeed Cache
            \do_action('litespeed_purge_all');
            // W3 Total Cache
            if (\function_exists('ReviewX\\w3tc_flush_all')) {
                w3tc_flush_all();
            }
            // WP Super Cache
            if (\function_exists('wp_cache_clear_cache')) {
                \wp_cache_clear_cache();
            }
            // WP Fastest Cache
            if (isset($GLOBALS['wp_fastest_cache']) && \method_exists($GLOBALS['wp_fastest_cache'], 'deleteCache')) {
                $GLOBALS['wp_fastest_cache']->deleteCache(\true);
            }
            // SiteGround Optimizer
            if (\function_exists('ReviewX\\sg_cachepress_purge_cache')) {
                sg_cachepress_purge_cache();
            }
            // WP-Optimize
            if (\class_exists('ReviewX\\WP_Optimize') && \function_exists('WP_Optimize') && \method_exists(\WP_Optimize(), 'get_page_cache')) {
                $pc = \WP_Optimize()->get_page_cache();
                if ($pc && \method_exists($pc, 'purge')) {
                    $pc->purge();
                }
            }
            \do_action('wpo_cache_flush');
            // Breeze (Cloudways)
            \do_action('breeze_clear_all_cache');
            // Hummingbird
            \do_action('wphb_clear_page_cache');
            // Cache Enabler
            \do_action('cache_enabler_clear_complete_cache');
            // Swift / Comet Cache
            \do_action('swift_performance_clear_all');
            if (\class_exists('ReviewX\\comet_cache') && \method_exists('\\comet_cache', 'clear')) {
                \ReviewX\comet_cache::clear();
            }
            // Autoptimize (page-cache-less but caches CSS/JS bundles)
            if (\class_exists('ReviewX\\autoptimizeCache') && \method_exists('\\autoptimizeCache', 'clearall')) {
                \ReviewX\autoptimizeCache::clearall();
            }
            // Cloudflare plugin
            \do_action('cloudflare_purge_everything');
            // Nginx helper
            \do_action('rt_nginx_helper_purge_all');
            // Varnish HTTP Purge
            \do_action('vhp_purge_all');
            // Pantheon
            if (\function_exists('ReviewX\\pantheon_wp_clear_edge_all')) {
                pantheon_wp_clear_edge_all();
            }
            // Kinsta
            if (isset($GLOBALS['kinsta_cache']) && !empty($GLOBALS['kinsta_cache']->kinsta_cache_purge) && \method_exists($GLOBALS['kinsta_cache']->kinsta_cache_purge, 'purge_complete_caches')) {
                $GLOBALS['kinsta_cache']->kinsta_cache_purge->purge_complete_caches();
            }
            // WP Engine
            if (\class_exists('ReviewX\\WpeCommon')) {
                foreach (['purge_memcached', 'purge_varnish_cache'] as $m) {
                    if (\method_exists('\\WpeCommon', $m)) {
                        \ReviewX\WpeCommon::$m();
                    }
                }
            }
            \do_action('reviewx_purge_all');
        });
    }
    /** Names of cache layers detected on this site (for diagnostics). */
    public static function detected() : array
    {
        $found = [];
        $checks = ['WP Rocket' => fn() => \function_exists('ReviewX\\rocket_clean_domain'), 'LiteSpeed Cache' => fn() => \defined('LSCWP_V'), 'W3 Total Cache' => fn() => \function_exists('ReviewX\\w3tc_flush_all'), 'WP Super Cache' => fn() => \function_exists('wp_cache_clear_cache'), 'WP Fastest Cache' => fn() => isset($GLOBALS['wp_fastest_cache']), 'SiteGround Optimizer' => fn() => \function_exists('ReviewX\\sg_cachepress_purge_cache'), 'WP-Optimize' => fn() => \class_exists('ReviewX\\WP_Optimize'), 'Breeze' => fn() => \defined('BREEZE_VERSION'), 'Hummingbird' => fn() => \defined('WPHB_VERSION'), 'Cache Enabler' => fn() => \defined('CACHE_ENABLER_VERSION'), 'Comet Cache' => fn() => \class_exists('ReviewX\\comet_cache'), 'Autoptimize' => fn() => \class_exists('ReviewX\\autoptimizeCache'), 'Cloudflare plugin' => fn() => \defined('CLOUDFLARE_PLUGIN_DIR'), 'Cloudflare (proxy)' => fn() => isset($_SERVER['HTTP_CF_RAY']), 'Nginx Helper' => fn() => \class_exists('ReviewX\\Nginx_Helper'), 'Varnish HTTP Purge' => fn() => \class_exists('ReviewX\\VarnishPurger'), 'Pantheon' => fn() => \function_exists('ReviewX\\pantheon_wp_clear_edge_all'), 'Kinsta' => fn() => isset($GLOBALS['kinsta_cache']), 'WP Engine' => fn() => \class_exists('ReviewX\\WpeCommon'), 'Persistent object cache' => fn() => \wp_using_ext_object_cache()];
        foreach ($checks as $name => $fn) {
            try {
                if ($fn()) {
                    $found[] = $name;
                }
            } catch (\Throwable $e) {
                /* ignore */
            }
        }
        return $found;
    }
    private static function safely(callable $fn) : void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            \ReviewX\Utilities\Helper::rvxLog('ReviewX cache purge failed: ' . $e->getMessage());
        }
    }
}
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
