<?php

namespace ReviewX\Cache;

\defined('ABSPATH') || exit;
/**
 * Storefront cache with O(1) group invalidation that works under any
 * persistent object cache.
 *
 * The old purge ran `DELETE FROM wp_options WHERE option_name LIKE
 * '_transient_rvx_%_reviews'`. With Redis/Memcached transients never touch
 * the options table, so on most managed hosts a newly approved review stayed
 * invisible on the storefront until the 1-hour TTL expired. Enumerating keys
 * is impossible in an object cache, so every key carries a group *version*;
 * flushing a group is one option write and every old key simply stops
 * matching. Stale entries expire on their own TTL.
 *
 * Values are stored exactly as given (never wp_slash()'d) and read back as-is.
 */
final class Store
{
    /** Per-product review pages/insight — invalidated per product on change. */
    public const STOREFRONT = 'storefront';
    /** Site-wide lists, site insight, shortcode/Google caches — any review change invalidates the group. */
    public const SITEWIDE = 'sitewide';
    /** Google Places reviews — only invalidated when Google settings change (API calls cost). */
    public const GOOGLE = 'google';
    public const ADMIN = 'admin';
    /** Questions & answers: first page per post and the list of posts that have questions (Qa\Snapshots). */
    public const QA = 'qa';
    private const VERSION_OPTION = 'rvx_cache_versions';
    private const PREFIX = 'rvx';
    /** @var array<string,int>|null */
    private static ?array $versions = null;
    public static function get(string $key, string $group = self::STOREFRONT)
    {
        return \get_transient(self::name($key, $group));
    }
    public static function set(string $key, $value, int $ttl, string $group = self::STOREFRONT) : bool
    {
        return \set_transient(self::name($key, $group), $value, $ttl);
    }
    public static function forget(string $key, string $group = self::STOREFRONT) : bool
    {
        return \delete_transient(self::name($key, $group));
    }
    /** Invalidate every key in the group at once. */
    public static function flush(string $group = self::STOREFRONT) : void
    {
        $versions = self::versions();
        $versions[$group] = (int) ($versions[$group] ?? 1) + 1;
        self::$versions = $versions;
        \update_option(self::VERSION_OPTION, $versions, \true);
    }
    public static function flushAll() : void
    {
        foreach ([self::STOREFRONT, self::SITEWIDE, self::GOOGLE, self::ADMIN, self::QA] as $group) {
            self::flush($group);
        }
    }
    /** Current version of a group — also handy as a cache-busting query param. */
    public static function version(string $group = self::STOREFRONT) : int
    {
        return (int) (self::versions()[$group] ?? 1);
    }
    /** Full transient name for a logical key, e.g. "19_latest_reviews" → "rvx_storefront3_19_latest_reviews". */
    public static function name(string $key, string $group = self::STOREFRONT) : string
    {
        $name = self::PREFIX . '_' . $group . self::version($group) . '_' . $key;
        // Transient names are capped at 172 chars (option_name minus the timeout prefix).
        return \strlen($name) > 150 ? self::PREFIX . '_' . $group . self::version($group) . '_' . \md5($key) : $name;
    }
    /** @return array<string,int> */
    private static function versions() : array
    {
        if (self::$versions === null) {
            $stored = \get_option(self::VERSION_OPTION, []);
            self::$versions = \is_array($stored) ? \array_map('intval', $stored) : [];
        }
        return self::$versions;
    }
}
