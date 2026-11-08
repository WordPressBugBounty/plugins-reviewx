<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/**
 * Per-post-type export lock with a heartbeat.
 *
 * The old fixed 10-minute transient could expire under a long export (limit
 * lifted) and let a second run start; a crashed run also left nothing
 * behind to detect. Here the holder refreshes the lock after every chunk, and
 * a lock without a heartbeat for STALE seconds is treated as abandoned.
 */
final class Lock
{
    public const STALE = 900;
    // 15 min without heartbeat → abandoned
    private string $key;
    public function __construct(string $postType)
    {
        $this->key = 'rvx_sync_lock_' . \sanitize_key($postType);
    }
    /** Try to take the lock. False when another export is alive. */
    public function acquire() : bool
    {
        $now = \time();
        $current = \get_transient($this->key);
        if ($current && (int) $current > $now - self::STALE) {
            return \false;
        }
        // wp_cache_add is atomic under a persistent object cache; the transient is
        // the durable copy for hosts without one.
        if (\function_exists('wp_cache_add') && !\wp_cache_add($this->key . '_cas', $now, 'reviewx', 30) && $current) {
            return \false;
        }
        \set_transient($this->key, $now, self::STALE);
        return \true;
    }
    public function heartbeat() : void
    {
        \set_transient($this->key, \time(), self::STALE);
    }
    public function release() : void
    {
        \delete_transient($this->key);
        if (\function_exists('wp_cache_delete')) {
            \wp_cache_delete($this->key . '_cas', 'reviewx');
        }
    }
    /** Unix time of the last heartbeat, or null. */
    public function since() : ?int
    {
        $current = \get_transient($this->key);
        return $current ? (int) $current : null;
    }
    public function held() : bool
    {
        $current = \get_transient($this->key);
        return $current && (int) $current > \time() - self::STALE;
    }
}
