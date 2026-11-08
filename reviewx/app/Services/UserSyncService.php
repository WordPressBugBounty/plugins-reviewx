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
     * Registered customers: users who reviewed something, placed an order, or
     * hold the `customer` role. Every other account (editors, subscribers,
     * admins) is not a customer and is no longer sent to the cloud.
     */
    public function syncUser(&$file)
    {
        $userCount = 0;
        $ids = $this->customerUserIds();
        if (!$ids) {
            return 0;
        }
        foreach (\array_chunk($ids, 100) as $chunk) {
            $users = DB::table('users')->select(['ID', 'display_name', 'user_email', 'user_status'])->whereIn('ID', $chunk)->get();
            foreach ($users as $user) {
                if (Helper::appendToJsonl($file, $this->formatUserData($user))) {
                    $userCount++;
                }
            }
        }
        return $userCount;
    }
    /** @return int[] */
    public function customerUserIds() : array
    {
        global $wpdb;
        $ids = [];
        // Review authors (any used post type; parent comments only).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_col("SELECT DISTINCT user_id FROM {$wpdb->comments} WHERE user_id > 0 AND comment_parent = 0 AND comment_type IN ('review', 'comment')");
        foreach ($rows as $id) {
            $ids[(int) $id] = \true;
        }
        // Order customers: HPOS table when present, legacy postmeta otherwise.
        if (self::hposEnabled()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col("SELECT DISTINCT customer_id FROM {$wpdb->prefix}wc_orders WHERE customer_id > 0");
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $rows = $wpdb->get_col("SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'shop_order' AND pm.meta_key = '_customer_user' AND pm.meta_value > 0");
        }
        foreach ((array) $rows as $id) {
            $ids[(int) $id] = \true;
        }
        // Accounts with the customer role.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_col($wpdb->prepare("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value LIKE %s", $wpdb->prefix . 'capabilities', '%' . $wpdb->esc_like('"customer"') . '%'));
        foreach ((array) $rows as $id) {
            $ids[(int) $id] = \true;
        }
        unset($ids[0]);
        $ids = \array_keys($ids);
        \sort($ids);
        return $ids;
    }
    /**
     * Sync WooCommerce guest customers (no WP user account) from wc_customer_lookup.
     * The users-table sync above only covers registered accounts, so guests who ordered
     * were previously only discovered via the last-60-days order scan — older guests
     * never became customers on the SaaS side. Identity matches the rest of the sync:
     * wp_id 0 + wp_unique_id "{site_uid}-md5(lowercase email)".
     */
    public function syncGuestCustomers(&$file) : int
    {
        $guestCount = 0;
        $seen = [];
        // Absent on older WooCommerce versions / installs where analytics never built its
        // lookup tables. Querying it blind would abort the whole sync.
        if (!Helper::tableExists('wc_customer_lookup')) {
            return 0;
        }
        DB::table('wc_customer_lookup')->select(['customer_id', 'user_id', 'first_name', 'last_name', 'email', 'country'])->orderBy('customer_id')->chunk(100, function ($customers) use(&$file, &$guestCount, &$seen) {
            foreach ($customers as $customer) {
                // Registered accounts are covered by the users-table sync.
                if (!empty($customer->user_id) || empty($customer->email) || !\is_email($customer->email)) {
                    continue;
                }
                $email_hash = \md5(\strtolower($customer->email));
                if (isset($seen[$email_hash])) {
                    continue;
                }
                $seen[$email_hash] = \true;
                $formattedGuest = CustomerPayload::guest($customer->email, \trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')), $customer->country ?? null);
                if (Helper::appendToJsonl($file, $formattedGuest)) {
                    $guestCount++;
                }
            }
        });
        return $guestCount;
    }
    /** WooCommerce stores orders in wc_orders (HPOS) — the postmeta path is authoritative otherwise. */
    public static function hposEnabled() : bool
    {
        if (\class_exists('ReviewX\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \method_exists('ReviewX\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled')) {
            return (bool) \ReviewX\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        }
        return Helper::tableExists('wc_orders');
    }
    public function formatUserData($user) : array
    {
        return CustomerPayload::registered((int) $user->ID, $user->display_name ?? null, $user->user_email ?? null, (int) $user->user_status);
    }
}
