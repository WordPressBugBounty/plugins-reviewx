<?php

namespace ReviewX\Sync\Bulk;

\defined('ABSPATH') || exit;
/**
 * Where the bulk sync keeps its place between requests.
 *
 * Three kinds of rows in the options table, all read and written directly: several PHP
 * processes (cron, loopback, an open admin screen) work on them at the same time, and a
 * persistent object cache or the per-request options cache would hand one of them old values.
 *
 *  - one request row per post type that is waiting to be exported,
 *  - one state row for the export being worked on,
 *  - one claim row, held by the only process allowed to work on it.
 *
 * `rvx_sync_active` is an ordinary autoloaded option: it says whether there is anything to look
 * at, so a normal page load never queries for it.
 */
final class JobStore
{
    public const ACTIVE = 'rvx_sync_active';
    public const STATE = 'rvx_sync_job';
    public const CLAIM = 'rvx_sync_claim';
    public const REQUEST = 'rvx_sync_request_';
    /* ---- requests --------------------------------------------------------- */
    /** Ask for an export of one post type. A second request before the first one starts replaces it. */
    public static function request(string $postType, string $from, int $notBefore = 0, int $retry = 0) : void
    {
        self::write(self::REQUEST . $postType, ['type' => $postType, 'from' => $from, 'not_before' => $notBefore, 'retry' => $retry, 'at' => \microtime(\true)]);
        // Another process may have cleared the flag since this request read it.
        \wp_cache_delete('alloptions', 'options');
        \wp_cache_delete('notoptions', 'options');
        \update_option(self::ACTIVE, '1', \true);
    }
    /** @return array<int, array> waiting requests, products first, then in the order they were made */
    public static function requests() : array
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- shared between processes, see the class comment
        $values = $wpdb->get_col($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like(self::REQUEST) . '%'));
        $out = [];
        foreach ((array) $values as $value) {
            $request = \json_decode((string) $value, \true);
            if (\is_array($request) && !empty($request['type'])) {
                $request['_raw'] = (string) $value;
                $out[] = $request;
            }
        }
        \usort($out, static function (array $a, array $b) : int {
            return [$a['type'] === 'product' ? 0 : 1, (float) $a['at']] <=> [$b['type'] === 'product' ? 0 : 1, (float) $b['at']];
        });
        return $out;
    }
    /** Take a request off the list. A newer request for the same type, made meanwhile, stays. */
    public static function take(array $request) : void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-delete, see the class comment
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::REQUEST . $request['type'], $request['_raw'] ?? ''));
    }
    /* ---- state ------------------------------------------------------------ */
    public static function state() : ?array
    {
        $state = \json_decode((string) self::read(self::STATE), \true);
        return \is_array($state) ? $state : null;
    }
    public static function saveState(array $state) : bool
    {
        return self::write(self::STATE, $state);
    }
    public static function active() : bool
    {
        return \get_option(self::ACTIVE) === '1';
    }
    /** Nothing left to do: forget the state, unless a request came in while the last run ended. */
    public static function finish() : void
    {
        self::remove(self::STATE);
        \delete_option(self::ACTIVE);
        if (self::requests()) {
            \update_option(self::ACTIVE, '1', \true);
        }
    }
    /** Forget everything, whoever is working on it (clear history, deactivation). */
    public static function wipe() : void
    {
        foreach (self::requests() as $request) {
            self::take($request);
        }
        self::remove(self::STATE);
        self::remove(self::CLAIM);
        \delete_option(self::ACTIVE);
    }
    /* ---- claim ------------------------------------------------------------ */
    /** @return string|null the claim to renew and release with, or null when another process holds it */
    public static function acquire(int $ttl) : ?string
    {
        global $wpdb;
        $mine = self::claimValue($ttl);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INSERT IGNORE on the unique option name is the lock
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::CLAIM, $mine));
        if ($inserted) {
            return $mine;
        }
        $current = (string) self::read(self::CLAIM);
        if ($current !== '' && (int) $current > \time()) {
            return null;
        }
        // The holder died without releasing it. Only one process can win this update.
        return self::swapClaim($current, $mine) ? $mine : null;
    }
    /** @return string|null the new claim, or null when it was lost to another process */
    public static function renew(string $claim, int $ttl) : ?string
    {
        $next = self::claimValue($ttl);
        return self::swapClaim($claim, $next) ? $next : null;
    }
    public static function release(string $claim) : void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-delete, see the class comment
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::CLAIM, $claim));
    }
    public static function claimed() : bool
    {
        return (int) self::read(self::CLAIM) > \time();
    }
    private static function swapClaim(string $from, string $to) : bool
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- compare-and-swap, see the class comment
        return (int) $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $to, self::CLAIM, $from)) === 1;
    }
    /** "{expiry}|{random}": the expiry reads as an int, the rest makes every value unique. */
    private static function claimValue(int $ttl) : string
    {
        return \time() + $ttl . '|' . \wp_generate_password(20, \false);
    }
    /* ---- rows ------------------------------------------------------------- */
    private static function read(string $name) : ?string
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- shared between processes, see the class comment
        return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
    }
    private static function write(string $name, array $value) : bool
    {
        global $wpdb;
        $json = (string) \wp_json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- shared between processes, see the class comment
        return \false !== $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, $json));
    }
    private static function remove(string $name) : void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- shared between processes, see the class comment
        $wpdb->delete($wpdb->options, ['option_name' => $name], ['%s']);
    }
}
