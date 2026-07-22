<?php

namespace ReviewX\Services;

\defined("ABSPATH") || exit;
use ReviewX\Utilities\Auth\Client;
use ReviewX\Utilities\Helper;
use ReviewX\WPDrill\Facades\DB;
class UserSyncService extends \ReviewX\Services\Service
{
    protected $users;
    public function syncUser(&$file)
    {
        $userCount = 0;
        DB::table('users')->select(['ID', 'display_name', 'user_email', 'user_status'])->chunk(100, function ($allUsers) use(&$file, &$userCount) {
            foreach ($allUsers as $user) {
                $formatedUser = $this->formatUserData($user);
                if (Helper::appendToJsonl($file, $formatedUser)) {
                    $userCount++;
                }
            }
        });
        return $userCount;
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
        DB::table('wc_customer_lookup')->select(['customer_id', 'user_id', 'first_name', 'last_name', 'email'])->chunk(100, function ($customers) use(&$file, &$guestCount, &$seen) {
            foreach ($customers as $customer) {
                // Registered accounts are covered by the users-table sync.
                if (!empty($customer->user_id) || empty($customer->email) || !is_email($customer->email)) {
                    continue;
                }
                $email_hash = \md5(\strtolower($customer->email));
                if (isset($seen[$email_hash])) {
                    continue;
                }
                $seen[$email_hash] = \true;
                $formattedGuest = ['rid' => 'rid://Customer/guest_' . $email_hash, 'wp_id' => 0, 'wp_unique_id' => Client::getUid() . '-' . $email_hash, 'name' => \trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? '')) ?: null, 'email' => $customer->email, 'avatar' => null, 'city' => null, 'phone' => null, 'address' => null, 'country' => null, 'status' => 1];
                if (Helper::appendToJsonl($file, $formattedGuest)) {
                    $guestCount++;
                }
            }
        });
        return $guestCount;
    }
    public function formatUserData($user) : array
    {
        return ['rid' => 'rid://Customer/' . (int) $user->ID, 'wp_id' => (int) $user->ID, 'name' => $user->display_name ?? null, 'email' => is_email($user->user_email) ? $user->user_email : '', 'avatar' => null, 'city' => null, 'phone' => null, 'address' => null, 'country' => null, 'status' => (int) $user->user_status];
    }
}
