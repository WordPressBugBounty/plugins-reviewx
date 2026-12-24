<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\Sync\Payload\CustomerPayload;
use ReviewX\WPDrill\Facades\DB;
class UserSyncService extends \ReviewX\Services\Service
{
    protected $users;
    /**
     * Registered customers, one line each.
     *
     * @param int[] $ids
     */
    public function renderUsers(array $ids, string &$out) : int
    {
        $count = 0;
        cache_users($ids);
        // their meta in one query instead of one per customer
        $users = DB::table('users')->select(['ID', 'display_name', 'user_email', 'user_status'])->whereIn('ID', $ids)->orderBy('ID')->get();
        Helper::failOnDbError();
        foreach ($users as $user) {
            if (Helper::appendToJsonl($out, $this->formatUserData($user))) {
                $count++;
            }
        }
        return $count;
    }
    /**
     * Registered customers: users who reviewed something, placed an order, or
     * hold the `customer` role. Every other account (editors, subscribers,
     * admins) is not a customer and is not sent to the cloud.
     *
     * The next $limit ids of each source are read and merged, so the lowest $limit of them are
     * complete and in order.
     *
     * @return int[] ascending
     */
    public function customerIdsAfter(int $after, int $limit) : array
    {
        global $wpdb;
        $queries = [
            // Review authors (any used post type; parent comments only).
            $wpdb->prepare("SELECT DISTINCT user_id FROM {$wpdb->comments} WHERE user_id > %d AND comment_parent = 0 AND comment_type IN ('review', 'comment') ORDER BY user_id LIMIT %d", $after, $limit),
            // Order customers: HPOS table when present, legacy postmeta otherwise.
            self::hposEnabled() ? $wpdb->prepare("SELECT DISTINCT customer_id FROM {$wpdb->prefix}wc_orders WHERE customer_id > %d ORDER BY customer_id LIMIT %d", $after, $limit) : $wpdb->prepare("SELECT DISTINCT CAST(pm.meta_value AS UNSIGNED) AS customer_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'shop_order' AND pm.meta_key = '_customer_user' AND CAST(pm.meta_value AS UNSIGNED) > %d ORDER BY customer_id LIMIT %d", $after, $limit),
            // Accounts with the customer role.
            $wpdb->prepare("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s AND user_id > %d ORDER BY user_id LIMIT %d", $wpdb->prefix . 'capabilities', '%' . $wpdb->esc_like('"customer"') . '%', $after, $limit),
        ];
        $ids = [];
        foreach ($queries as $query) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepared above; ids of a full export, no WordPress API unites these sources
            foreach ($wpdb->get_col($query) as $id) {
                $ids[(int) $id] = \true;
            }
            Helper::failOnDbError();
        }
        $ids = \array_keys($ids);
        \sort($ids);
        return \array_slice($ids, 0, $limit);
    }
    /**
     * WooCommerce guest customers (no WP user account) from wc_customer_lookup.
     * The users-table export above only covers registered accounts, so guests who ordered
     * would otherwise only be discovered via the last-60-days order scan. A guest with several
     * rows is taken once, from the first.
     *
     * @return int[] customer_id, ascending
     */
    public function guestIdsAfter(int $after, int $limit) : array
    {
        global $wpdb;
        // Absent on older WooCommerce versions / installs where analytics never built its
        // lookup tables. Querying it blind would abort the whole sync.
        if (!Helper::tableExists('wc_customer_lookup')) {
            return [];
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce analytics table, no API lists it
        return \array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT c.customer_id FROM {$wpdb->prefix}wc_customer_lookup c WHERE c.customer_id > %d AND (c.user_id IS NULL OR c.user_id = 0) AND c.email <> '' AND NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}wc_customer_lookup d WHERE d.email = c.email AND d.customer_id < c.customer_id AND (d.user_id IS NULL OR d.user_id = 0)) ORDER BY c.customer_id LIMIT %d", $after, $limit)));
    }
    /**
     * Guest customers, one line each. Identity matches the rest of the sync:
     * wp_id 0 + wp_unique_id "{site_uid}-md5(lowercase email)".
     *
     * @param int[] $ids
     */
    public function renderGuests(array $ids, string &$out) : int
    {
        $count = 0;
        $customers = DB::table('wc_customer_lookup')->select(['customer_id', 'user_id', 'first_name', 'last_name', 'email', 'country'])->whereIn('customer_id', $ids)->orderBy('customer_id')->get();
        Helper::failOnDbError();
        foreach ($customers as $customer) {
            // Registered accounts are covered by the users-table sync.
            if (!empty($customer->user_id) || empty($customer->email) || !\is_email($customer->email)) {
                continue;
            }
            if (Helper::appendToJsonl($out, CustomerPayload::guest($customer->email, \trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')), $customer->country ?? null))) {
                $count++;
            }
        }
        return $count;
    }
    /** WooCommerce stores orders in wc_orders (HPOS) — the postmeta path is authoritative otherwise. */
    public static function hposEnabled() : bool
    {
        if (\class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \method_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled')) {
            return (bool) \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }
        return Helper::tableExists('wc_orders');
    }
    public function formatUserData($user) : array
    {
        return CustomerPayload::registered((int) $user->ID, $user->display_name ?? null, $user->user_email ?? null, (int) $user->user_status);
    }
}
